<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Engine\Runner;
use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\ExecutionException;
use Nextras\Migrations\LogicException;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class RunnerTransactionsTest extends Tester\TestCase
{
	private TestDriver $driver;

	private TestExtensionHandler $handler;


	protected function setUp(): void
	{
		parent::setUp();
		$this->driver = new TestDriver();
		$this->driver->transactionalDdl = true;
		$this->handler = new TestExtensionHandler();
	}


	public function testDefaultTransactions(): void
	{
		Assert::same(Runner::TRANSACTIONS_PER_RUN, (new Runner($this->driver, new TestPrinter()))->getTransactions());

		$this->driver->transactionalDdl = false;
		Assert::same(Runner::TRANSACTIONS_PER_MIGRATION, (new Runner($this->driver, new TestPrinter()))->getTransactions());
	}


	public function testInvalidTransactions(): void
	{
		Assert::exception(
			fn() => new Runner($this->driver, new TestPrinter(), 'foo'),
			LogicException::class,
			'Unknown transactions "foo", expected "perRun", "perMigration" or "none".',
		);

		$this->driver->transactionalDdl = false;
		Assert::exception(
			fn() => new Runner($this->driver, new TestPrinter(), Runner::TRANSACTIONS_PER_RUN),
			LogicException::class,
			'Transactions "perRun" require a database which rolls back DDL statements, but %a% commits them implicitly. Use "perMigration" or "none".',
		);
	}


	public function testPerRun(): void
	{
		$this->runMigrations(Runner::TRANSACTIONS_PER_RUN, ['001.sql' => '', '002.sql' => '']);

		Assert::same([
			'setupConnection', 'lock', 'createTable', 'getAllMigrations',
			'beginTransaction',
			'insertMigration structures/001.sql', 'markMigrationAsReady structures/001.sql',
			'insertMigration structures/002.sql', 'markMigrationAsReady structures/002.sql',
			'commitTransaction',
			'unlock',
		], $this->driver->log);
	}


	public function testPerRunWithNoTransactionMigration(): void
	{
		$this->runMigrations(Runner::TRANSACTIONS_PER_RUN, [
			'001.sql' => '',
			'002.sql' => "-- nextras-migrations: no-transaction\n",
			'003.sql' => '',
			'004.sql' => '',
		]);

		Assert::same([
			'setupConnection', 'lock', 'createTable', 'getAllMigrations',
			'beginTransaction',
			'insertMigration structures/001.sql', 'markMigrationAsReady structures/001.sql',
			'commitTransaction',
			'insertMigration structures/002.sql', 'markMigrationAsReady structures/002.sql',
			'beginTransaction',
			'insertMigration structures/003.sql', 'markMigrationAsReady structures/003.sql',
			'insertMigration structures/004.sql', 'markMigrationAsReady structures/004.sql',
			'commitTransaction',
			'unlock',
		], $this->driver->log);
	}


	public function testPerMigration(): void
	{
		$this->runMigrations(Runner::TRANSACTIONS_PER_MIGRATION, [
			'001.sql' => '',
			'002.sql' => "-- nextras-migrations: no-transaction\n",
			'003.sql' => '',
		]);

		Assert::same([
			'setupConnection', 'lock', 'createTable', 'getAllMigrations',
			'beginTransaction',
			'insertMigration structures/001.sql', 'markMigrationAsReady structures/001.sql',
			'commitTransaction',
			'insertMigration structures/002.sql', 'markMigrationAsReady structures/002.sql',
			'beginTransaction',
			'insertMigration structures/003.sql', 'markMigrationAsReady structures/003.sql',
			'commitTransaction',
			'unlock',
		], $this->driver->log);
	}


	public function testNone(): void
	{
		$this->runMigrations(Runner::TRANSACTIONS_NONE, ['001.sql' => '', '002.sql' => '']);

		Assert::same([
			'setupConnection', 'lock', 'createTable', 'getAllMigrations',
			'insertMigration structures/001.sql', 'markMigrationAsReady structures/001.sql',
			'insertMigration structures/002.sql', 'markMigrationAsReady structures/002.sql',
			'unlock',
		], $this->driver->log);
	}


	public function testPerRunFailure(): void
	{
		$this->handler->failures['003.sql'] = new \RuntimeException('syntax error');

		$e = Assert::exception(
			fn() => $this->runMigrations(Runner::TRANSACTIONS_PER_RUN, ['001.sql' => '', '002.sql' => '', '003.sql' => '']),
			ExecutionException::class,
			'Executing migration "%a%/003.sql" has failed. Migrations "structures/001.sql", "structures/002.sql" executed earlier in the same transaction have been rolled back.',
		);
		Assert::same('syntax error', $e->getPrevious()->getMessage());

		Assert::same([
			'setupConnection', 'lock', 'createTable', 'getAllMigrations',
			'beginTransaction',
			'insertMigration structures/001.sql', 'markMigrationAsReady structures/001.sql',
			'insertMigration structures/002.sql', 'markMigrationAsReady structures/002.sql',
			'insertMigration structures/003.sql',
			'rollbackTransaction',
			'getAllMigrations',
			'unlock',
		], $this->driver->log);
		Assert::same([], $this->driver->migrations);
	}


	public function testPerMigrationFailureWithImplicitCommit(): void
	{
		$this->driver->transactionalDdl = false;
		$this->handler = new class($this->driver) extends TestExtensionHandler {
			public function __construct(private TestDriver $driver)
			{
			}


			public function execute(File $file): int
			{
				$this->driver->commitImplicitly(); // as MySQL does on a DDL statement
				return parent::execute($file);
			}
		};
		$this->handler->failures['002.sql'] = new \RuntimeException('syntax error');

		Assert::exception(
			fn() => $this->runMigrations(Runner::TRANSACTIONS_PER_MIGRATION, ['001.sql' => '', '002.sql' => '']),
			ExecutionException::class,
			'Executing migration "%a%/002.sql" has failed. The database committed part of the migration implicitly (MySQL commits DDL statements), so it could not be rolled back. Please fix this manually or reset the migrations.',
		);
		Assert::same(['001.sql' => true, '002.sql' => false], $this->getStoredMigrations());
	}


	public function testNoTransactionFailure(): void
	{
		$this->handler->failures['002.sql'] = new \RuntimeException('syntax error');

		Assert::exception(
			fn() => $this->runMigrations(Runner::TRANSACTIONS_PER_RUN, ['001.sql' => '', '002.sql' => "-- nextras-migrations: no-transaction\n"]),
			ExecutionException::class,
			'Executing migration "%a%/002.sql" has failed. The migration ran outside of a transaction, so the queries executed before the failure stay applied. Please fix this manually or reset the migrations.',
		);

		Assert::same([
			'setupConnection', 'lock', 'createTable', 'getAllMigrations',
			'beginTransaction',
			'insertMigration structures/001.sql', 'markMigrationAsReady structures/001.sql',
			'commitTransaction',
			'insertMigration structures/002.sql',
			'getAllMigrations',
			'unlock',
		], $this->driver->log);
		Assert::same(['001.sql' => true, '002.sql' => false], $this->getStoredMigrations());
	}


	public function testCommitFailure(): void
	{
		$this->driver->failures['commitTransaction'] = new \RuntimeException('deferred constraint violated');

		Assert::exception(
			fn() => $this->runMigrations(Runner::TRANSACTIONS_PER_RUN, ['001.sql' => '', '002.sql' => '']),
			ExecutionException::class,
			'Committing the transaction has failed. Migrations "structures/001.sql", "structures/002.sql" executed earlier in the same transaction have been rolled back.',
		);
		Assert::same([], $this->driver->migrations);
	}


	/**
	 * @param  array<string, string> $files (name => content)
	 */
	private function runMigrations(string $transactions, array $files): void
	{
		$dir = TEMP_DIR . '/structures';
		@mkdir($dir); // @ - directory may already exist
		foreach ($files as $name => $content) {
			file_put_contents("$dir/$name", $content);
		}

		$group = new Group();
		$group->name = 'structures';
		$group->directory = $dir;
		$group->dependencies = [];
		$group->enabled = true;

		$runner = new Runner($this->driver, new TestPrinter(), $transactions);
		$runner->addGroup($group);
		$runner->addExtensionHandler('sql', $this->handler);
		$runner->run(Runner::MODE_CONTINUE);
	}


	/**
	 * @return array<string, bool> (file name => completed)
	 */
	private function getStoredMigrations(): array
	{
		$result = [];
		foreach ($this->driver->migrations as $migration) {
			$result[$migration->filename] = $migration->completed;
		}
		return $result;
	}
}


(new RunnerTransactionsTest)->run();
