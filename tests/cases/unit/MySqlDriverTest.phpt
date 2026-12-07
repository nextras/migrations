<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Mockery;
use Nextras;
use Nextras\Migrations\Drivers\MySqlDriver;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class MySqlDriverTest extends Tester\TestCase
{
	public function testSetupConnectionDisablesForeignKeyChecksByDefault(): void
	{
		$dbal = $this->createDbal([
			'SET NAMES "utf8mb4"',
			'SET foreign_key_checks = 0',
			'SET time_zone = "SYSTEM"',
			'SET sql_mode = "TRADITIONAL"',
		]);

		(new MySqlDriver($dbal))->setupConnection();
		Mockery::close();
		Assert::true(true);
	}


	public function testSetupConnectionKeepsForeignKeyChecks(): void
	{
		$dbal = $this->createDbal([
			'SET NAMES "utf8mb4"',
			'SET time_zone = "SYSTEM"',
			'SET sql_mode = "TRADITIONAL"',
		]);

		(new MySqlDriver($dbal, disableForeignKeyChecks: false))->setupConnection();
		Mockery::close();
		Assert::true(true);
	}


	/**
	 * @param list<string> $expectedQueries
	 */
	private function createDbal(array $expectedQueries): Nextras\Migrations\IDbal
	{
		$dbal = Mockery::mock(Nextras\Migrations\IDbal::class);
		$dbal->shouldReceive('escapeIdentifier')->with('migrations')->andReturn('`migrations`');
		foreach ($expectedQueries as $expectedQuery) {
			$dbal->shouldReceive('exec')->once()->ordered()->with($expectedQuery)->andReturn(0);
		}

		return $dbal;
	}
}


(new MySqlDriverTest)->run();
