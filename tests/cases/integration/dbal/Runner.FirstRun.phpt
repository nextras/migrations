<?php declare(strict_types = 1);

/**
 * @testCase
 * @dataProvider ../../../dbals.ini
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Engine\Runner;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../../bootstrap.php';


class FirstRunTest extends IntegrationTestCase
{
	public function testReset(): void
	{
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

		$migrations = $this->driver->getAllMigrations();
		Assert::count(5, $migrations);

		Assert::same('001.sql', $migrations[0]->filename);
		Assert::type('string', $migrations[0]->checksum);
		Assert::same(true, $migrations[0]->completed);
		Assert::type('DateTimeImmutable', $migrations[0]->executedAt);
		Assert::same('structures', $migrations[0]->group);

		Assert::same('002.sql', $migrations[1]->filename);
		Assert::type('string', $migrations[1]->checksum);
		Assert::same(true, $migrations[1]->completed);
		Assert::type('DateTimeImmutable', $migrations[1]->executedAt);
		Assert::same('structures', $migrations[1]->group);

		Assert::same('003.sql', $migrations[2]->filename);
		Assert::type('string', $migrations[2]->checksum);
		Assert::same(true, $migrations[2]->completed);
		Assert::type('DateTimeImmutable', $migrations[2]->executedAt);
		Assert::same('basic-data', $migrations[2]->group);
	}


	public function testContinue(): void
	{
		$this->runner->run(Runner::MODE_CONTINUE);
		Assert::same([
			'Nextras Migrations',
			'CONTINUE',
			'5 migrations need to be executed.',
			'- structures/001.sql; 1 queries; XX s',
			'- structures/002.sql; 1 queries; XX s',
			'- basic-data/003.sql; 2 queries; XX s',
			'- dummy-data/004.sql; 1 queries; XX s',
			'- structures/005.sql; 1 queries; XX s',
			'OK',
		], $this->printer->lines);

		$migrations = $this->driver->getAllMigrations();
		Assert::count(5, $migrations);

		Assert::same('001.sql', $migrations[0]->filename);
		Assert::type('string', $migrations[0]->checksum);
		Assert::same(true, $migrations[0]->completed);
		Assert::type('DateTimeImmutable', $migrations[0]->executedAt);
		Assert::same('structures', $migrations[0]->group);

		Assert::same('002.sql', $migrations[1]->filename);
		Assert::type('string', $migrations[1]->checksum);
		Assert::same(true, $migrations[1]->completed);
		Assert::type('DateTimeImmutable', $migrations[1]->executedAt);
		Assert::same('structures', $migrations[1]->group);

		Assert::same('003.sql', $migrations[2]->filename);
		Assert::type('string', $migrations[2]->checksum);
		Assert::same(true, $migrations[2]->completed);
		Assert::type('DateTimeImmutable', $migrations[2]->executedAt);
		Assert::same('basic-data', $migrations[2]->group);
	}


	public function testStatus(): void
	{
		$this->runner->run(Runner::MODE_STATUS);
		Assert::same([
			'Nextras Migrations',
			'STATUS',
			'No migration has been executed yet.',
			'5 migrations need to be executed:',
			'- structures/001.sql',
			'- structures/002.sql',
			'- basic-data/003.sql',
			'- dummy-data/004.sql',
			'- structures/005.sql',
			'OK',
		], $this->printer->lines);

		Assert::count(0, $this->driver->getAllMigrations());
	}


	public function testInit(): void
	{
		$options = Tester\Environment::loadData();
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


(new FirstRunTest)->run();
