<?php declare(strict_types = 1);

/**
 * @testCase
 * @dataProvider ../../../dbals.ini
 */

namespace NextrasTests\Migrations;

use DateTime;
use Nextras\Migrations\Entities\Migration;
use Tester\Assert;

require __DIR__ . '/../../../bootstrap.php';


class DriverTest extends IntegrationTestCase
{
	public function testMigrationLifecycle(): void
	{
		$this->driver->createTable();
		$this->driver->createTable(); // already exists
		Assert::same([], $this->driver->getAllMigrations());

		$first = $this->createMigration('structures', '001.sql', '2020-01-02 03:04:05');
		$second = $this->createMigration('basic-data', '002.sql', '2020-01-02 03:04:06');
		$this->driver->insertMigration($second);
		$this->driver->insertMigration($first);
		Assert::true($first->id > 0);
		Assert::notSame($first->id, $second->id);

		$this->driver->markMigrationAsReady($first);

		// the timezone of executedAt depends on DBAL, compare timestamps
		$migrations = $this->driver->getAllMigrations();
		Assert::same([
			[$first->id, 'structures', '001.sql', md5('001.sql'), $first->executedAt->getTimestamp(), true],
			[$second->id, 'basic-data', '002.sql', md5('002.sql'), $second->executedAt->getTimestamp(), false],
		], array_map(fn(Migration $migration): array => [
			$migration->id,
			$migration->group,
			$migration->filename,
			$migration->checksum,
			$migration->executedAt->getTimestamp(),
			$migration->completed,
		], $migrations));
	}


	public function testTransactions(): void
	{
		$this->driver->createTable();

		$this->driver->beginTransaction();
		$this->driver->insertMigration($this->createMigration('structures', '001.sql', '2020-01-02 03:04:05'));
		$this->driver->rollbackTransaction();
		Assert::same([], $this->driver->getAllMigrations());

		$this->driver->beginTransaction();
		$this->driver->insertMigration($this->createMigration('structures', '001.sql', '2020-01-02 03:04:05'));
		$this->driver->commitTransaction();
		Assert::count(1, $this->driver->getAllMigrations());
	}


	public function testDropTable(): void
	{
		$this->driver->createTable();
		$this->driver->insertMigration($this->createMigration('structures', '001.sql', '2020-01-02 03:04:05'));

		$this->driver->dropTable();
		Assert::exception(fn() => $this->driver->getAllMigrations(), \Exception::class);

		$this->driver->createTable();
		Assert::same([], $this->driver->getAllMigrations());
	}


	public function testLock(): void
	{
		$this->driver->lock();
		$this->driver->unlock();

		// the lock can be acquired again after it has been released
		$this->driver->lock();
		$this->driver->unlock();

		Assert::true(true);
	}


	public function testLoadFile(): void
	{
		// creates 3 tables, including the migrations table, and inserts into 2 of them
		Assert::same(5, $this->driver->loadFile($this->fixtureDir . '/3ok.sql'));
		Assert::count(3, $this->driver->getAllMigrations());
	}


	protected function getGroups(string $dir): array
	{
		return [];
	}


	private function createMigration(string $group, string $filename, string $executedAt): Migration
	{
		$migration = new Migration();
		$migration->group = $group;
		$migration->filename = $filename;
		$migration->checksum = md5($filename);
		$migration->executedAt = new DateTime($executedAt);
		return $migration;
	}
}


(new DriverTest)->run();
