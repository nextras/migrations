<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use DateTime;
use Nextras\Migrations\Engine\Runner;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\ExecutionException;
use Nextras\Migrations\LockException;
use Nextras\Migrations\LogicException;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class RunnerModesTest extends Tester\TestCase
{
	private TestDriver $driver;

	private TestPrinter $printer;

	private TestExtensionHandler $handler;

	private Runner $runner;

	private string $dir;


	protected function setUp(): void
	{
		parent::setUp();

		$this->dir = TEMP_DIR . '/runner';
		mkdir($this->dir . '/structures', recursive: true);
		mkdir($this->dir . '/data');
		file_put_contents($this->dir . '/structures/001.sql', 'CREATE TABLE a;');
		file_put_contents($this->dir . '/data/002.sql', 'INSERT INTO a;');
		file_put_contents($this->dir . '/structures/003.sql', 'ALTER TABLE a;');

		$this->driver = new TestDriver();
		$this->printer = new TestPrinter();
		$this->handler = new TestExtensionHandler();

		$this->runner = new Runner($this->driver, $this->printer);
		$this->runner->addGroup($this->createGroup('structures'));
		$this->runner->addGroup($this->createGroup('data', ['structures']));
		$this->runner->addExtensionHandler('sql', $this->handler);
	}


	public function testContinue(): void
	{
		$this->driver->addMigration('structures', '001.sql', md5('CREATE TABLE a;'));

		$this->runner->run(Runner::MODE_CONTINUE);

		Assert::same([
			'setupConnection',
			'lock',
			'createTable',
			'getAllMigrations',
			'beginTransaction',
			'insertMigration data/002.sql',
			'markMigrationAsReady data/002.sql',
			'commitTransaction',
			'beginTransaction',
			'insertMigration structures/003.sql',
			'markMigrationAsReady structures/003.sql',
			'commitTransaction',
			'unlock',
		], $this->driver->log);

		Assert::same(['data/002.sql', 'structures/003.sql'], $this->handler->executed);

		Assert::same([
			'Nextras Migrations',
			'CONTINUE',
			'2 migrations need to be executed.',
			'- data/002.sql; 2 queries; XX s',
			'- structures/003.sql; 2 queries; XX s',
			'OK',
		], $this->printer->lines);

		Assert::count(3, $this->driver->migrations);
		$migration = $this->driver->migrations[1];
		Assert::same('data', $migration->group);
		Assert::same('002.sql', $migration->filename);
		Assert::same(md5('INSERT INTO a;'), $migration->checksum);
		Assert::true($migration->completed);
		Assert::true($migration->executedAt > new DateTime('-1 minute'));
		Assert::true($migration->executedAt <= new DateTime());
	}


	public function testContinueWithNothingToExecute(): void
	{
		$this->driver->addMigration('structures', '001.sql', md5('CREATE TABLE a;'));
		$this->driver->addMigration('data', '002.sql', md5('INSERT INTO a;'));
		$this->driver->addMigration('structures', '003.sql', md5('ALTER TABLE a;'));

		$this->runner->run(Runner::MODE_CONTINUE);

		Assert::same(['setupConnection', 'lock', 'createTable', 'getAllMigrations', 'unlock'], $this->driver->log);
		Assert::same([], $this->handler->executed);
		Assert::same([
			'Nextras Migrations',
			'CONTINUE',
			'No migration needs to be executed.',
			'OK',
		], $this->printer->lines);
	}


	public function testReset(): void
	{
		// reset ignores the state of executed migrations
		$this->driver->addMigration('structures', '001.sql', 'changed checksum');
		$this->driver->addMigration('data', '002.sql', md5('INSERT INTO a;'), completed: false);
		$this->driver->addMigration('unknown', '000.sql', md5(''));

		$this->runner->run(Runner::MODE_RESET);

		Assert::same([
			'setupConnection',
			'lock',
			'emptyDatabase',
			'createTable',
			'getAllMigrations',
			'beginTransaction',
			'insertMigration structures/001.sql',
			'markMigrationAsReady structures/001.sql',
			'commitTransaction',
			'beginTransaction',
			'insertMigration data/002.sql',
			'markMigrationAsReady data/002.sql',
			'commitTransaction',
			'beginTransaction',
			'insertMigration structures/003.sql',
			'markMigrationAsReady structures/003.sql',
			'commitTransaction',
			'unlock',
		], $this->driver->log);

		Assert::same(['structures/001.sql', 'data/002.sql', 'structures/003.sql'], $this->handler->executed);
		Assert::same([
			'Nextras Migrations',
			'RESET',
			'3 migrations need to be executed.',
			'- structures/001.sql; 2 queries; XX s',
			'- data/002.sql; 2 queries; XX s',
			'- structures/003.sql; 2 queries; XX s',
			'OK',
		], $this->printer->lines);
	}


	public function testInit(): void
	{
		// init prints all migrations, it neither reads nor changes the database
		$this->driver->addMigration('structures', '001.sql', md5('CREATE TABLE a;'));

		$this->runner->run(Runner::MODE_INIT);

		Assert::same(['setupConnection'], $this->driver->log);
		Assert::same([], $this->handler->executed);
		Assert::same(
			"CREATE TABLE migrations;\n\n" .
			"INSERT INTO migrations VALUES ('structures', '001.sql', '" . md5('CREATE TABLE a;') . "');\n" .
			"INSERT INTO migrations VALUES ('data', '002.sql', '" . md5('INSERT INTO a;') . "');\n" .
			"INSERT INTO migrations VALUES ('structures', '003.sql', '" . md5('ALTER TABLE a;') . "');\n\n",
			$this->printer->out,
		);
	}


	public function testStatus(): void
	{
		$this->driver->addMigration('structures', '001.sql', md5('CREATE TABLE a;'));

		$this->runner->run(Runner::MODE_STATUS);

		Assert::same(['setupConnection', 'lock', 'createTable', 'getAllMigrations', 'unlock'], $this->driver->log);
		Assert::same([], $this->handler->executed);
		Assert::same([
			'Nextras Migrations',
			'STATUS',
			'1 migration has been executed.',
			'2 migrations need to be executed:',
			'- data/002.sql',
			'- structures/003.sql',
			'OK',
		], $this->printer->lines);
	}


	public function testStatusWithInvalidState(): void
	{
		// status fails whenever continue would fail
		$this->driver->addMigration('structures', '001.sql', md5('CREATE TABLE a;'), completed: false);

		Assert::exception(
			fn() => $this->runner->run(Runner::MODE_STATUS),
			LogicException::class,
			'Previously executed migration "structures/001.sql" did not succeed %A%',
		);

		Assert::same(['setupConnection', 'lock', 'createTable', 'getAllMigrations', 'unlock'], $this->driver->log);
		Assert::same([], $this->handler->executed);
	}


	public function testFailedMigrationIsRolledBack(): void
	{
		$this->handler->failures['002.sql'] = new \RuntimeException('syntax error');

		$e = Assert::exception(
			fn() => $this->runner->run(Runner::MODE_CONTINUE),
			ExecutionException::class,
			'Executing migration "%a%/data/002.sql" has failed.',
		);
		Assert::type(\RuntimeException::class, $e->getPrevious());
		Assert::same('syntax error', $e->getPrevious()->getMessage());

		Assert::same([
			'setupConnection',
			'lock',
			'createTable',
			'getAllMigrations',
			'beginTransaction',
			'insertMigration structures/001.sql',
			'markMigrationAsReady structures/001.sql',
			'commitTransaction',
			'beginTransaction',
			'insertMigration data/002.sql',
			'rollbackTransaction',
			'getAllMigrations', // checks what the rollback left in the database
			'unlock',
		], $this->driver->log);

		Assert::same(['structures/001.sql', 'data/002.sql'], $this->handler->executed);
		Assert::count(1, $this->driver->migrations);
		Assert::match('ERROR: Executing migration "%a%/data/002.sql" has failed.', end($this->printer->lines));
	}


	public function testFailedLock(): void
	{
		$this->driver->failures['lock'] = new LockException('Unable to acquire a lock.');

		Assert::exception(
			fn() => $this->runner->run(Runner::MODE_CONTINUE),
			LockException::class,
			'Unable to acquire a lock.',
		);

		Assert::same(['setupConnection', 'lock'], $this->driver->log);
		Assert::same(['ERROR: Unable to acquire a lock.'], $this->printer->lines);
	}


	public function testInvalidStateUnlocks(): void
	{
		$this->driver->addMigration('structures', '001.sql', 'changed checksum');

		Assert::exception(
			fn() => $this->runner->run(Runner::MODE_CONTINUE),
			LogicException::class,
			'Previously executed migration "structures/001.sql" has been changed. %A%',
		);

		Assert::same(['setupConnection', 'lock', 'createTable', 'getAllMigrations', 'unlock'], $this->driver->log);
		Assert::same([], $this->handler->executed);
	}


	/**
	 * @param  list<string> $dependencies
	 */
	private function createGroup(string $name, array $dependencies = []): Group
	{
		$group = new Group();
		$group->name = $name;
		$group->enabled = true;
		$group->directory = $this->dir . '/' . $name;
		$group->dependencies = $dependencies;
		return $group;
	}
}


(new RunnerModesTest)->run();
