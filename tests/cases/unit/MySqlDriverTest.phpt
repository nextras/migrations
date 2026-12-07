<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Mockery;
use Mockery\MockInterface;
use Nextras\Migrations\Drivers\MySqlDriver;
use Nextras\Migrations\IDbal;
use Nextras\Migrations\LockException;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class MySqlDriverTest extends Tester\TestCase
{
	private const LOCK_NAME_SQL = "SHA2(CONCAT('Nextras.Migrations', '-', DATABASE()), 256)";

	private IDbal|MockInterface $dbal;

	private MySqlDriver $driver;


	protected function setUp(): void
	{
		parent::setUp();
		$this->dbal = Mockery::mock(IDbal::class);
		$this->dbal->shouldReceive('escapeIdentifier')->andReturnUsing(fn(string $value): string => "`$value`");
		$this->dbal->shouldReceive('escapeString')->andReturnUsing(fn(string $value): string => "'$value'");
		$this->dbal->shouldReceive('exec')->with(Mockery::pattern('#^SET #')); // session setup

		$this->driver = new MySqlDriver($this->dbal, 'm');
		$this->driver->setupConnection();
	}


	/**
	 * @dataProvider provideLockData
	 */
	public function testLock(mixed $result, bool $acquired): void
	{
		$this->dbal->shouldReceive('query')->once()->with('SELECT GET_LOCK(' . self::LOCK_NAME_SQL . ', 3) AS `result`')->andReturn([['result' => $result]]);

		if ($acquired) {
			$this->driver->lock();
		} else {
			Assert::exception(fn() => $this->driver->lock(), LockException::class, 'Unable to acquire a lock.');
		}
	}


	/**
	 * @dataProvider provideLockData
	 */
	public function testUnlock(mixed $result, bool $released): void
	{
		$this->dbal->shouldReceive('query')->once()->with('SELECT RELEASE_LOCK(' . self::LOCK_NAME_SQL . ') AS `result`')->andReturn([['result' => $result]]);

		if ($released) {
			$this->driver->unlock();
		} else {
			Assert::exception(fn() => $this->driver->unlock(), LockException::class, 'Unable to release a lock.');
		}
	}


	public function provideLockData(): array
	{
		return [
			[1, true],
			['1', true],
			[0, false], // lock held by another session, or the lock was not held by this session
			[null, false], // error, or the lock does not exist
		];
	}


	public function testGetAllMigrations(): void
	{
		$this->dbal->shouldReceive('query')->once()->with('SELECT * FROM `m` ORDER BY `executed`')->andReturn([
			['id' => '1', 'group' => 'structures', 'file' => '001.sql', 'checksum' => 'a', 'executed' => '2020-01-02 03:04:05', 'ready' => '1'],
			['id' => 2, 'group' => 'structures', 'file' => '002.sql', 'checksum' => 'b', 'executed' => new DateTimeImmutable('2020-01-02 03:04:06'), 'ready' => 1],
			['id' => 3, 'group' => 'basic-data', 'file' => '003.sql', 'checksum' => 'c', 'executed' => new DateTime('2020-01-02 03:04:07'), 'ready' => 0],
		]);

		$migrations = $this->driver->getAllMigrations();
		Assert::count(3, $migrations);

		Assert::same(1, $migrations[0]->id);
		Assert::same('structures', $migrations[0]->group);
		Assert::same('001.sql', $migrations[0]->filename);
		Assert::same('a', $migrations[0]->checksum);
		Assert::true($migrations[0]->completed);

		Assert::same(2, $migrations[1]->id);
		Assert::true($migrations[1]->completed);

		Assert::same(3, $migrations[2]->id);
		Assert::same('basic-data', $migrations[2]->group);
		Assert::false($migrations[2]->completed);

		foreach ($migrations as $i => $migration) {
			Assert::type(DateTimeImmutable::class, $migration->executedAt);
			Assert::same('2020-01-02 03:04:0' . (5 + $i) . ' Europe/Prague', $migration->executedAt->format('Y-m-d H:i:s e'));
		}
	}


	public function testGetAllMigrationsKeepsTimezoneAndMicroseconds(): void
	{
		$executedAt = new DateTimeImmutable('2020-01-02 03:04:05.123456', new DateTimeZone('America/New_York'));
		$this->dbal->shouldReceive('query')->once()->andReturn([
			['id' => 1, 'group' => 'structures', 'file' => '001.sql', 'checksum' => 'a', 'executed' => $executedAt, 'ready' => 1],
		]);

		$migrations = $this->driver->getAllMigrations();
		Assert::type(DateTimeImmutable::class, $migrations[0]->executedAt);
		Assert::same('2020-01-02 03:04:05.123456 America/New_York', $migrations[0]->executedAt->format('Y-m-d H:i:s.u e'));
	}


	protected function tearDown(): void
	{
		parent::tearDown();
		Mockery::close();
	}
}


(new MySqlDriverTest)->run();
