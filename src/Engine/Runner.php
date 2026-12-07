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
use Nextras\Migrations\LogicException;


class Runner
{
	/** @const modes */
	const MODE_CONTINUE = 'continue';
	const MODE_RESET = 'reset';
	const MODE_INIT = 'init';

	/** @var array<string, IExtensionHandler> (extension => IExtensionHandler) */
	private array $extensionsHandlers = [];

	/** @var list<Group> */
	private array $groups = [];

	private Finder $finder;

	private OrderResolver $orderResolver;


	public function __construct(
		private IDriver $driver,
		private IPrinter $printer,
	)
	{
		$this->finder = new Finder;
		$this->orderResolver = new OrderResolver;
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

			try {
				$this->printer->printIntro($mode);
				if ($mode === self::MODE_RESET) {
					$this->driver->emptyDatabase();
				}

				$this->driver->createTable();
				$migrations = $this->driver->getAllMigrations();
				$files = $this->finder->find($this->groups, array_keys($this->extensionsHandlers));
				$toExecute = $this->orderResolver->resolve($migrations, $this->groups, $files, $mode);
				$this->printer->printToExecute($toExecute);

				foreach ($toExecute as $file) {
					$time = microtime(true);
					$queriesCount = $this->execute($file);
					$this->printer->printExecute($file, $queriesCount, microtime(true) - $time);
				}

			} catch (\Throwable $e) {
				// also for a DBAL exception or an Error, a long-running process would keep the lock otherwise
				try {
					$this->driver->unlock();
				} catch (\Throwable) {
					// an unlock failure must not hide the original exception
				}
				throw $e;
			}

			$this->driver->unlock();
			$this->printer->printDone();

		} catch (Exception $e) {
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
		$this->driver->beginTransaction();

		try {
			$migration = new Migration;
			$migration->group = $file->group->name;
			$migration->filename = $file->name;
			$migration->checksum = $file->checksum;
			$migration->executedAt = new DateTime('now');

			$this->driver->insertMigration($migration);

			try {
				$queriesCount = $this->getExtension($file->extension)->execute($file);

			} catch (\Exception $e) {
				throw new ExecutionException(sprintf('Executing migration "%s" has failed.', $file->path), 0, $e);
			}

			$this->driver->markMigrationAsReady($migration);
			$this->driver->commitTransaction();

		} catch (\Throwable $e) {
			// also when COMMIT fails: SQLite then keeps the transaction open, and the next run on this connection would see it as committed
			try {
				$this->driver->rollbackTransaction();
			} catch (\Throwable) {
				// a rollback failure must not hide the original exception, e.g. SQLite has already rolled back after "database or disk is full"
			}
			throw $e;
		}

		return $queriesCount;
	}
}
