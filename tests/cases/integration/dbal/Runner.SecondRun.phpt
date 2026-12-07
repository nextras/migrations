<?php declare(strict_types = 1);

/**
 * @testCase
 * @dataProvider ../../../dbals.ini
 */

namespace NextrasTests\Migrations;

use Nextras;
use Nextras\Migrations\Engine\Runner;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../../bootstrap.php';


class SecondRunTest extends IntegrationTestCase
{
	public function testReset(): void
	{
		$this->driver->loadFile($this->fixtureDir . '/3ok.sql');
		Assert::count(3, $this->driver->getAllMigrations());

		$this->runner->run(Runner::MODE_RESET);
		Assert::same([
			'Nextras Migrations',
			'RESET',
			'5 migrations need to be executed.',
			'- structures/001.sql; 1 queries; XX s',
			'- structures/002.sql; 1 queries; XX s',
			'- basic-data/003.sql; 2 queries; XX s',
			'- dummy-data/004.sql; 1 queries; XX s',
			'- structures/005.sql; 1 queries; XX s',
			'OK',
		], $this->printer->lines);

		Assert::count(5, $this->driver->getAllMigrations());
	}


	public function testContinueOk(): void
	{
		$this->driver->loadFile($this->fixtureDir . '/3ok.sql');
		Assert::count(3, $this->driver->getAllMigrations());

		$this->runner->run(Runner::MODE_CONTINUE);
		Assert::same([
			'Nextras Migrations',
			'CONTINUE',
			'2 migrations need to be executed.',
			'- dummy-data/004.sql; 1 queries; XX s',
			'- structures/005.sql; 1 queries; XX s',
			'OK',
		], $this->printer->lines);

		Assert::count(5, $this->driver->getAllMigrations());
	}


	public function testContinueError(): void
	{
		$this->driver->loadFile($this->fixtureDir . '/2ok, 1ko.sql');
		Assert::count(3, $this->driver->getAllMigrations());

		Assert::throws(fn() => $this->runner->run(Runner::MODE_CONTINUE), Nextras\Migrations\LogicException::class);

		Assert::same([
			'Nextras Migrations',
			'CONTINUE',
			'ERROR: Previously executed migration "basic-data/003.sql" did not succeed and its changes may have been applied only partially. Please revert them manually and delete its record from the migrations table to run it again.',
		], $this->printer->lines);

		Assert::count(3, $this->driver->getAllMigrations());
	}


	public function testStatusOk(): void
	{
		$this->driver->loadFile($this->fixtureDir . '/3ok.sql');
		Assert::count(3, $this->driver->getAllMigrations());

		$this->runner->run(Runner::MODE_STATUS);
		Assert::same([
			'Nextras Migrations',
			'STATUS',
			'3 migrations have been executed.',
			'2 migrations need to be executed:',
			'- dummy-data/004.sql',
			'- structures/005.sql',
			'OK',
		], $this->printer->lines);

		Assert::count(3, $this->driver->getAllMigrations());
	}


	public function testStatusError(): void
	{
		$this->driver->loadFile($this->fixtureDir . '/2ok, 1ko.sql');
		Assert::count(3, $this->driver->getAllMigrations());

		Assert::throws(fn() => $this->runner->run(Runner::MODE_STATUS), Nextras\Migrations\LogicException::class);

		Assert::same([
			'Nextras Migrations',
			'STATUS',
			'ERROR: Previously executed migration "basic-data/003.sql" did not succeed and its changes may have been applied only partially. Please revert them manually and delete its record from the migrations table to run it again.',
		], $this->printer->lines);

		Assert::count(3, $this->driver->getAllMigrations());
	}


	public function testInit(): void
	{
		$options = Tester\Environment::loadData();
		$this->driver->loadFile($this->fixtureDir . '/3ok.sql');
		$this->runner->run(Runner::MODE_INIT);

		$files = [
			__DIR__ . "/Runner.FirstRun.init.$options[driver].$options[dbal].txt",
			__DIR__ . "/Runner.FirstRun.init.$options[driver].txt",
		];

		foreach ($files as $file) {
			if (is_file($file)) {
				Assert::matchFile($file, $this->printer->out);
				break;
			}
		}
	}

}


(new SecondRunTest)->run();
