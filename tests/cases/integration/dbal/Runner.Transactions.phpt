<?php declare(strict_types = 1);

/**
 * @testCase
 * @dataProvider ../../../dbals.ini
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Engine\Runner;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\ExecutionException;
use Nextras\Migrations\Extensions\SqlHandler;
use Nextras\Migrations\LogicException;
use Tester\Assert;
use Tester\Environment;

require __DIR__ . '/../../../bootstrap.php';


class TransactionsTest extends IntegrationTestCase
{
	public function testDefaultTransactions(): void
	{
		$expected = $this->driver->supportsTransactionalDdl() ? Runner::TRANSACTIONS_PER_RUN : Runner::TRANSACTIONS_PER_MIGRATION;
		Assert::same($expected, $this->runner->getTransactions());
	}


	public function testPerRun(): void
	{
		if (!$this->driver->supportsTransactionalDdl()) {
			Assert::exception(fn() => new Runner($this->driver, $this->printer, Runner::TRANSACTIONS_PER_RUN), LogicException::class);
			return;
		}

		Assert::exception(
			fn() => $this->runMigrations(Runner::TRANSACTIONS_PER_RUN, __DIR__ . '/../../../fixtures/transactions'),
			ExecutionException::class,
			'Executing migration "%a%/003.sql" has failed. Migrations "transactions/001.sql", "transactions/002.sql" executed earlier in the same transaction have been rolled back.',
		);

		Assert::same([], $this->getStoredMigrations());
		Assert::false($this->tableExists('t1'));
		Assert::false($this->tableExists('t2'));
	}


	public function testPerMigration(): void
	{
		$run = fn() => $this->runMigrations(Runner::TRANSACTIONS_PER_MIGRATION, __DIR__ . '/../../../fixtures/transactions');

		if ($this->driver->supportsTransactionalDdl()) {
			Assert::exception($run, ExecutionException::class, 'Executing migration "%a%/003.sql" has failed.');
			Assert::same(['transactions/001.sql' => true, 'transactions/002.sql' => true], $this->getStoredMigrations());
			Assert::false($this->tableExists('t2'));

		} else {
			Assert::exception(
				$run,
				ExecutionException::class,
				'Executing migration "%a%/003.sql" has failed. The database committed part of the migration implicitly (MySQL commits DDL statements), so it could not be rolled back. Please fix this manually or reset the migrations.',
			);
			Assert::same(['transactions/001.sql' => true, 'transactions/002.sql' => true, 'transactions/003.sql' => false], $this->getStoredMigrations());
			Assert::true($this->tableExists('t2'));
		}
	}


	public function testNone(): void
	{
		Assert::exception(
			fn() => $this->runMigrations(Runner::TRANSACTIONS_NONE, __DIR__ . '/../../../fixtures/transactions'),
			ExecutionException::class,
			'Executing migration "%a%/003.sql" has failed. The migration ran outside of a transaction, so the queries executed before the failure stay applied. Please fix this manually or reset the migrations.',
		);

		Assert::same(['transactions/001.sql' => true, 'transactions/002.sql' => true, 'transactions/003.sql' => false], $this->getStoredMigrations());
		Assert::true($this->tableExists('t2'));
	}


	public function testNoTransactionMigration(): void
	{
		if (!$this->driver->supportsTransactionalDdl()) {
			Environment::skip('MySQL has no statements which must run outside of a transaction.');
		}

		// 002.sql runs a statement which fails inside of a transaction (VACUUM)
		Assert::exception(
			fn() => $this->runMigrations(null, $this->fixtureDir . '/no-transaction'),
			ExecutionException::class,
			'Executing migration "%a%/003.sql" has failed.',
		);

		Assert::same(['transactions/001.sql' => true, 'transactions/002.sql' => true], $this->getStoredMigrations());
		Assert::true($this->tableExists('t1'));
		Assert::false($this->tableExists('t2'));
	}


	protected function getGroups(string $dir): array
	{
		return [];
	}


	/**
	 * @param  Runner::TRANSACTIONS_*|null $transactions
	 */
	private function runMigrations(?string $transactions, string $dir): void
	{
		$group = new Group();
		$group->name = 'transactions';
		$group->directory = $dir;
		$group->dependencies = [];
		$group->enabled = true;

		$runner = new Runner($this->driver, $this->printer, $transactions);
		$runner->addGroup($group);
		$runner->addExtensionHandler('sql', new SqlHandler($this->driver));
		$runner->run(Runner::MODE_CONTINUE);
	}


	/**
	 * @return array<string, bool> (group/file => completed)
	 */
	private function getStoredMigrations(): array
	{
		$result = [];
		foreach ($this->driver->getAllMigrations() as $migration) {
			$result["$migration->group/$migration->filename"] = $migration->completed;
		}
		ksort($result);
		return $result;
	}


	private function tableExists(string $name): bool
	{
		try {
			$this->dbal->query('SELECT 1 FROM ' . $this->dbal->escapeIdentifier($name));
			return true;

		} catch (\Throwable) {
			return false;
		}
	}
}


(new TransactionsTest)->run();
