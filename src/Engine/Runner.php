<?php declare(strict_types = 1);

/**
 * This file is part of the Nextras community extensions of Nette Framework
 *
 * @license    New BSD License
 * @link       https://github.com/nextras/migrations
 */

namespace Nextras\Migrations\Engine;

use DateTime;
use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\Entities\Migration;
use Nextras\Migrations\Exception;
use Nextras\Migrations\ExecutionException;
use Nextras\Migrations\IConfiguration;
use Nextras\Migrations\IDriver;
use Nextras\Migrations\IExtensionHandler;
use Nextras\Migrations\IPrinter;
use Nextras\Migrations\LockException;
use Nextras\Migrations\LogicException;


class Runner
{
	/** @const modes */
	const MODE_CONTINUE = 'continue';
	const MODE_RESET = 'reset';
	const MODE_INIT = 'init';
	const MODE_STATUS = 'status';

	/** all migrations of a run are executed in a single transaction (requires transactional DDL) */
	const TRANSACTIONS_PER_RUN = 'perRun';

	/** each migration is executed in its own transaction */
	const TRANSACTIONS_PER_MIGRATION = 'perMigration';

	/** migrations are executed without transactions */
	const TRANSACTIONS_NONE = 'none';

	/** @var array<string, IExtensionHandler> (extension => IExtensionHandler) */
	private array $extensionsHandlers = [];

	/** @var list<Group> */
	private array $groups = [];

	private Finder $finder;

	private OrderResolver $orderResolver;

	/** @var self::TRANSACTIONS_* */
	private string $transactions;

	private bool $inTransaction = false;

	/** @var list<File> migrations executed in the open transaction */
	private array $uncommittedFiles = [];


	/**
	 * @param  self::TRANSACTIONS_*|null $transactions null for perRun if the database supports transactional DDL, perMigration otherwise
	 */
	public function __construct(
		private IDriver $driver,
		private IPrinter $printer,
		?string $transactions = null,
	)
	{
		$this->finder = new Finder;
		$this->orderResolver = new OrderResolver;
		$this->transactions = $this->resolveTransactions($transactions);
	}


	/**
	 * @return self::TRANSACTIONS_*
	 */
	public function getTransactions(): string
	{
		return $this->transactions;
	}


	public function addGroup(Group $group): self
	{
		$this->groups[] = $group;
		return $this;
	}


	public function addExtensionHandler(string $extension, IExtensionHandler $handler): self
	{
		if (isset($this->extensionsHandlers[$extension])) {
			throw new LogicException("Extension '$extension' has already been defined.");
		}

		$this->extensionsHandlers[$extension] = $handler;
		return $this;
	}


	/**
	 * @param  self::MODE_*   $mode
	 */
	public function run(string $mode = self::MODE_CONTINUE, ?IConfiguration $config = null): void
	{
		if ($config) {
			foreach ($config->getGroups() as $group) {
				$this->addGroup($group);
			}

			foreach ($config->getExtensionHandlers() as $ext => $handler) {
				$this->addExtensionHandler($ext, $handler);
			}
		}

		if ($mode === self::MODE_INIT) {
			$this->driver->setupConnection();
			$this->printer->printSource($this->driver->getInitTableSource() . "\n");
			$files = $this->finder->find($this->groups, array_keys($this->extensionsHandlers));
			$files = $this->orderResolver->resolve([], $this->groups, $files, self::MODE_RESET);
			$this->printer->printSource($this->driver->getInitMigrationsSource($files));
			return;
		}

		try {

			$this->driver->setupConnection();
			$this->driver->lock();

			$this->printer->printIntro($mode);
			if ($mode === self::MODE_RESET) {
				$this->driver->emptyDatabase();
			}

			$this->driver->createTable();
			$migrations = $this->driver->getAllMigrations();
			$files = $this->finder->find($this->groups, array_keys($this->extensionsHandlers));

			if ($mode === self::MODE_STATUS) {
				$toExecute = $this->orderResolver->resolve($migrations, $this->groups, $files, self::MODE_CONTINUE);
				$this->printer->printStatus($migrations, $toExecute);

			} else {
				$toExecute = $this->orderResolver->resolve($migrations, $this->groups, $files, $mode);
				$this->printer->printToExecute($toExecute);

				foreach ($toExecute as $file) {
					$time = microtime(true);
					$queriesCount = $this->execute($file);
					$this->printer->printExecute($file, $queriesCount, microtime(true) - $time);
				}
			}

			$this->commit();
			$this->driver->unlock();
			$this->printer->printDone();

		} catch (LockException $e) {
			$this->printer->printError($e);

		} catch (Exception $e) {
			$this->rollback();
			$this->driver->unlock();
			$this->printer->printError($e);
		}
	}


	public function getExtension(string $name): IExtensionHandler
	{
		if (!isset($this->extensionsHandlers[$name])) {
			throw new LogicException("Extension '$name' not found.");
		}

		return $this->extensionsHandlers[$name];
	}


	/**
	 * @return int  number of executed queries
	 */
	protected function execute(File $file): int
	{
		$transactional = $this->isTransactional($file);

		if (!$transactional) {
			$this->commit(); // migrations executed earlier in the same perRun transaction

		} elseif (!$this->inTransaction) {
			$this->driver->beginTransaction();
			$this->inTransaction = true;
		}

		$migration = new Migration;
		$migration->group = $file->group->name;
		$migration->filename = $file->name;
		$migration->checksum = $file->checksum;
		$migration->executedAt = new DateTime('now');

		$this->driver->insertMigration($migration);

		try {
			$queriesCount = $this->getExtension($file->extension)->execute($file);

		} catch (\Throwable $e) {
			throw $this->rollbackAfterFailure(sprintf('Executing migration "%s" has failed.', $file->path), $e, $file);
		}

		$this->driver->markMigrationAsReady($migration);

		if ($transactional) {
			$this->uncommittedFiles[] = $file;
			if ($this->transactions === self::TRANSACTIONS_PER_MIGRATION) {
				$this->commit();
			}
		}

		return $queriesCount;
	}


	protected function isTransactional(File $file): bool
	{
		return $file->transactional && $this->transactions !== self::TRANSACTIONS_NONE;
	}


	/**
	 * @return self::TRANSACTIONS_*
	 */
	private function resolveTransactions(?string $transactions): string
	{
		$transactionalDdl = $this->driver->supportsTransactionalDdl();

		if ($transactions === null) {
			return $transactionalDdl ? self::TRANSACTIONS_PER_RUN : self::TRANSACTIONS_PER_MIGRATION;

		} elseif ($transactions === self::TRANSACTIONS_PER_RUN && !$transactionalDdl) {
			throw new LogicException(sprintf(
				'Transactions "%s" require a database which rolls back DDL statements, but %s commits them implicitly. Use "%s" or "%s".',
				$transactions, get_class($this->driver), self::TRANSACTIONS_PER_MIGRATION, self::TRANSACTIONS_NONE
			));

		} elseif (!in_array($transactions, [self::TRANSACTIONS_PER_RUN, self::TRANSACTIONS_PER_MIGRATION, self::TRANSACTIONS_NONE], true)) {
			throw new LogicException(sprintf(
				'Unknown transactions "%s", expected "%s", "%s" or "%s".',
				$transactions, self::TRANSACTIONS_PER_RUN, self::TRANSACTIONS_PER_MIGRATION, self::TRANSACTIONS_NONE
			));
		}

		return $transactions;
	}


	private function commit(): void
	{
		if (!$this->inTransaction) {
			return;
		}

		try {
			$this->driver->commitTransaction();

		} catch (\Throwable $e) {
			throw $this->rollbackAfterFailure('Committing the transaction has failed.', $e);
		}

		$this->inTransaction = false;
		$this->uncommittedFiles = [];
	}


	/**
	 * Rolls back the open transaction and describes what the failure left in the database.
	 */
	private function rollbackAfterFailure(string $message, \Throwable $e, ?File $failedFile = null): ExecutionException
	{
		$uncommittedFiles = $this->uncommittedFiles;
		$this->rollback();

		try {
			$stored = [];
			foreach ($this->driver->getAllMigrations() as $migration) {
				$stored["$migration->group/$migration->filename"] = true;
			}

		} catch (\Throwable) {
			return new ExecutionException($message, 0, $e); // the connection is unusable, the state of the database is unknown
		}

		$rolledBack = [];
		foreach ($uncommittedFiles as $file) {
			if (!isset($stored["{$file->group->name}/$file->name"])) {
				$rolledBack[] = "{$file->group->name}/$file->name";
			}
		}

		if ($rolledBack) {
			$message .= sprintf(
				' Migration%s "%s" executed earlier in the same transaction %s been rolled back.',
				count($rolledBack) > 1 ? 's' : '', implode('", "', $rolledBack), count($rolledBack) > 1 ? 'have' : 'has'
			);
		}

		if ($failedFile !== null && isset($stored["{$failedFile->group->name}/$failedFile->name"])) {
			$message .= $this->isTransactional($failedFile)
				? ' The database committed part of the migration implicitly (MySQL commits DDL statements), so it could not be rolled back.'
				: ' The migration ran outside of a transaction, so the queries executed before the failure stay applied.';
			$message .= ' Please fix this manually or reset the migrations.';
		}

		return new ExecutionException($message, 0, $e);
	}


	/**
	 * Rolls back the open transaction, ignoring errors (e.g. if the migration has already ended the transaction).
	 */
	private function rollback(): void
	{
		if (!$this->inTransaction) {
			return;
		}

		$this->inTransaction = false;
		$this->uncommittedFiles = [];

		try {
			$this->driver->rollbackTransaction();

		} catch (\Throwable) {
		}
	}
}
