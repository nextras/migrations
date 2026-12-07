<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Mockery;
use Nextras;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class PgSqlDriverTest extends Tester\TestCase
{
	/**
	 * @dataProvider provideEmptyDatabaseData
	 */
	public function testEmptyDatabase(array $extraSchemas, array $expectedQueries): void
	{
		$dbal = Mockery::mock(Nextras\Migrations\IDbal::class);
		$dbal->shouldReceive('escapeIdentifier')->andReturnUsing(fn(string $value): string => '"' . $value . '"');

		foreach ($expectedQueries as $expectedQuery) {
			$dbal->shouldReceive('exec')->once()->ordered()->with($expectedQuery);
		}

		$driver = new Nextras\Migrations\Drivers\PgSqlDriver($dbal, 'migrations', 'app', $extraSchemas);
		$driver->setupConnection();
		$driver->emptyDatabase();

		Mockery::close();
		Assert::true(true);
	}


	public function testLock(): void
	{
		$dbal = Mockery::mock(Nextras\Migrations\IDbal::class);
		$dbal->shouldReceive('exec')->once()->ordered()->with('SELECT pg_advisory_lock(-2099128779216184107)');
		$dbal->shouldReceive('exec')->once()->ordered()->with('SELECT pg_advisory_unlock(-2099128779216184107)');

		$driver = new Nextras\Migrations\Drivers\PgSqlDriver($dbal);
		$driver->lock();
		$driver->unlock();

		Mockery::close();
		Assert::true(true);
	}


	public function testLockFailure(): void
	{
		$dbal = Mockery::mock(Nextras\Migrations\IDbal::class);
		$dbal->shouldReceive('exec')->andThrow(new \RuntimeException('canceling statement due to lock timeout'));

		$driver = new Nextras\Migrations\Drivers\PgSqlDriver($dbal);

		$e = Assert::exception(fn() => $driver->lock(), Nextras\Migrations\LockException::class, 'Unable to acquire a lock.');
		Assert::same('canceling statement due to lock timeout', $e->getPrevious()->getMessage());

		$e = Assert::exception(fn() => $driver->unlock(), Nextras\Migrations\LockException::class, 'Unable to release a lock.');
		Assert::same('canceling statement due to lock timeout', $e->getPrevious()->getMessage());

		Mockery::close();
	}


	protected function provideEmptyDatabaseData(): array
	{
		return [
			[
				[], [
					'DROP SCHEMA IF EXISTS "app" CASCADE',
					'CREATE SCHEMA "app"',
				],
			],
			[
				['accounting', 'audit'], [
					'DROP SCHEMA IF EXISTS "app", "accounting", "audit" CASCADE',
					'CREATE SCHEMA "app"',
					'CREATE SCHEMA "accounting"',
					'CREATE SCHEMA "audit"',
				],
			],
			[
				['accounting', 'app', 'accounting'], [
					'DROP SCHEMA IF EXISTS "app", "accounting" CASCADE',
					'CREATE SCHEMA "app"',
					'CREATE SCHEMA "accounting"',
				],
			],
		];
	}
}


(new PgSqlDriverTest)->run();
