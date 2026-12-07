<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Mockery;
use Mockery\MockInterface;
use Nextras\Migrations\Engine\Runner;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\ExecutionException;
use Nextras\Migrations\IDriver;
use Nextras\Migrations\IExtensionHandler;
use Nextras\Migrations\LockException;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class RunnerTest extends Tester\TestCase
{
	private IDriver|MockInterface $driver;

	private IExtensionHandler|MockInterface $handler;

	private TestPrinter $printer;

	private Runner $runner;


	protected function setUp(): void
	{
		parent::setUp();

		Tester\Helpers::purge(TEMP_DIR . '/structures');
		file_put_contents(TEMP_DIR . '/structures/001.sql', 'SELECT 1');

		$group = new Group();
		$group->enabled = true;
		$group->name = 'structures';
		$group->directory = TEMP_DIR . '/structures';
		$group->dependencies = [];

		$this->driver = Mockery::mock(IDriver::class);
		$this->driver->shouldReceive('setupConnection', 'lock', 'createTable', 'beginTransaction', 'insertMigration', 'markMigrationAsReady', 'commitTransaction')->byDefault();
		$this->driver->shouldReceive('getAllMigrations')->andReturn([])->byDefault();

		$this->handler = Mockery::mock(IExtensionHandler::class);
		$this->handler->shouldReceive('execute')->andReturn(1)->byDefault();

		$this->printer = new TestPrinter();
		$this->runner = new Runner($this->driver, $this->printer);
		$this->runner->addGroup($group);
		$this->runner->addExtensionHandler('sql', $this->handler);
	}


	public function testSuccessfulRunUnlocks(): void
	{
		$this->driver->shouldReceive('commitTransaction')->once()->ordered();
		$this->driver->shouldReceive('unlock')->once()->ordered();

		$this->runner->run(Runner::MODE_CONTINUE);
		Assert::same('OK', end($this->printer->lines));
	}


	public function testFailedMigrationIsRolledBackAndUnlocks(): void
	{
		$this->handler->shouldReceive('execute')->andThrow(new \RuntimeException('syntax error'));
		$this->driver->shouldReceive('rollbackTransaction')->once()->ordered();
		$this->driver->shouldReceive('unlock')->once()->ordered();

		$e = Assert::exception(fn() => $this->runner->run(Runner::MODE_CONTINUE), ExecutionException::class, 'Executing migration "%a%001.sql" has failed.');
		Assert::same('syntax error', $e->getPrevious()->getMessage());
		Assert::match('ERROR: Executing migration "%a%001.sql" has failed.', end($this->printer->lines));
	}


	public function testErrorInMigrationIsRolledBackAndUnlocks(): void
	{
		$this->handler->shouldReceive('execute')->andThrow(new \Error('Call to undefined function foo()'));
		$this->driver->shouldReceive('rollbackTransaction')->once()->ordered();
		$this->driver->shouldReceive('unlock')->once()->ordered();

		Assert::exception(fn() => $this->runner->run(Runner::MODE_CONTINUE), \Error::class, 'Call to undefined function foo()');
		$this->assertNoResultPrinted();
	}


	public function testFailedCommitIsRolledBackAndUnlocks(): void
	{
		// SQLite keeps the transaction open when COMMIT fails with "database is locked"
		$this->driver->shouldReceive('commitTransaction')->andThrow(new \RuntimeException('database is locked'));
		$this->driver->shouldReceive('rollbackTransaction')->once()->ordered();
		$this->driver->shouldReceive('unlock')->once()->ordered();

		Assert::exception(fn() => $this->runner->run(Runner::MODE_CONTINUE), \RuntimeException::class, 'database is locked');
		$this->assertNoResultPrinted();
	}


	public function testFailedRollbackDoesNotHideMigrationFailure(): void
	{
		// SQLite has already rolled back after "INSERT OR ROLLBACK", so ROLLBACK fails
		$this->handler->shouldReceive('execute')->andThrow(new \RuntimeException('UNIQUE constraint failed'));
		$this->driver->shouldReceive('rollbackTransaction')->once()->ordered()->andThrow(new \RuntimeException('cannot rollback - no transaction is active'));
		$this->driver->shouldReceive('unlock')->once()->ordered();

		$e = Assert::exception(fn() => $this->runner->run(Runner::MODE_CONTINUE), ExecutionException::class, 'Executing migration "%a%001.sql" has failed.');
		Assert::same('UNIQUE constraint failed', $e->getPrevious()->getMessage());
	}


	public function testFailedRollbackDoesNotHideCommitFailure(): void
	{
		// SQLite has already rolled back after "database or disk is full", so ROLLBACK fails
		$this->driver->shouldReceive('commitTransaction')->andThrow(new \RuntimeException('database or disk is full'));
		$this->driver->shouldReceive('rollbackTransaction')->once()->ordered()->andThrow(new \RuntimeException('cannot rollback - no transaction is active'));
		$this->driver->shouldReceive('unlock')->once()->ordered();

		Assert::exception(fn() => $this->runner->run(Runner::MODE_CONTINUE), \RuntimeException::class, 'database or disk is full');
		$this->assertNoResultPrinted();
	}


	public function testDbalExceptionOutsideMigrationUnlocks(): void
	{
		$this->driver->shouldReceive('createTable')->andThrow(new \RuntimeException('database is locked'));
		$this->driver->shouldReceive('rollbackTransaction')->never();
		$this->driver->shouldReceive('unlock')->once();

		Assert::exception(fn() => $this->runner->run(Runner::MODE_CONTINUE), \RuntimeException::class, 'database is locked');
		$this->assertNoResultPrinted();
	}


	public function testFailedLockDoesNotUnlock(): void
	{
		$this->driver->shouldReceive('lock')->andThrow(new LockException('Unable to acquire a lock.'));
		$this->driver->shouldReceive('unlock')->never();

		Assert::exception(fn() => $this->runner->run(Runner::MODE_CONTINUE), LockException::class, 'Unable to acquire a lock.');
		Assert::same('ERROR: Unable to acquire a lock.', end($this->printer->lines));
	}


	public function testFailedUnlockDoesNotHideOriginalException(): void
	{
		// with a printer that does not rethrow, reporting the unlock failure instead would make run() return normally
		$this->driver->shouldReceive('createTable')->andThrow(new \RuntimeException('database is locked'));
		$this->driver->shouldReceive('unlock')->once()->andThrow(new LockException('Unable to release a lock.', 0, new \RuntimeException('connection lost')));

		Assert::exception(fn() => $this->runner->run(Runner::MODE_CONTINUE), \RuntimeException::class, 'database is locked');
		$this->assertNoResultPrinted();
	}


	public function testFailedUnlockAfterSuccessIsReported(): void
	{
		$this->driver->shouldReceive('unlock')->once()->andThrow(new LockException('Unable to release a lock.'));

		Assert::exception(fn() => $this->runner->run(Runner::MODE_CONTINUE), LockException::class, 'Unable to release a lock.');
		Assert::same('ERROR: Unable to release a lock.', end($this->printer->lines));
	}


	protected function tearDown(): void
	{
		parent::tearDown();
		Mockery::close();
	}


	private function assertNoResultPrinted(): void
	{
		Assert::same([], preg_grep('#^(OK|ERROR:)#', $this->printer->lines));
	}
}


(new RunnerTest)->run();
