<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Mockery;
use Nextras\Migrations\Bridges\PsrLog\PsrLogPrinter;
use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\Entities\Migration;
use Nextras\Migrations\LogicException;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class PsrLogPrinterTest extends Tester\TestCase
{
	public function testStatus(): void
	{
		$group = new Group();
		$group->name = 'structures';

		$file = new File();
		$file->group = $group;
		$file->name = '002.sql';

		$logger = Mockery::mock(LoggerInterface::class);
		$logger->shouldReceive('info')->once()->ordered()->with('Nextras Migrations: 1 migration has been executed');
		$logger->shouldReceive('info')->once()->ordered()->with('Nextras Migrations: 1 migration needs to be executed');
		$logger->shouldReceive('info')->once()->ordered()->with('Nextras Migrations: structures/002.sql needs to be executed');

		$printer = new PsrLogPrinter($logger);
		$printer->printStatus([new Migration()], [$file]);

		Mockery::close();
		Assert::true(true);
	}


	public function testStatusEmpty(): void
	{
		$logger = Mockery::mock(LoggerInterface::class);
		$logger->shouldReceive('info')->once()->ordered()->with('Nextras Migrations: no migration has been executed yet');
		$logger->shouldReceive('info')->once()->ordered()->with('Nextras Migrations: no migration needs to be executed');

		$printer = new PsrLogPrinter($logger);
		$printer->printStatus([], []);

		Mockery::close();
		Assert::true(true);
	}


	public function testLog(): void
	{
		$logger = $this->createLogger();
		$printer = new PsrLogPrinter($logger);

		$printer->printIntro('continue');
		$printer->printToExecute([]);
		$printer->printToExecute([$this->createFile()]);
		$printer->printToExecute([$this->createFile(), $this->createFile()]);
		$printer->printExecute($this->createFile(), 3, 0.1234);
		$printer->printDone();
		$printer->printSource('CREATE TABLE a;');

		Assert::same([
			['info', 'Nextras Migrations: started in continue mode', []],
			['info', 'Nextras Migrations: no migration needs to be executed', []],
			['info', 'Nextras Migrations: 1 migration needs to be executed', []],
			['info', 'Nextras Migrations: 2 migrations need to be executed', []],
			['info', 'Nextras Migrations: structures/001.sql successfully executed', ['queryCount' => 3, 'timeMs' => 123.0]],
			['info', 'Nextras Migrations: done', []],
			['debug', "Nextras Migrations: init source:\n\nCREATE TABLE a;", []],
		], $logger->records);
	}


	public function testPrintError(): void
	{
		$logger = $this->createLogger();
		$printer = new PsrLogPrinter($logger);
		$e = new LogicException('Something went wrong.');

		Assert::same($e, Assert::throws(fn() => $printer->printError($e), LogicException::class));
		Assert::same([], $logger->records);
	}


	private function createLogger(): AbstractLogger
	{
		return new class extends AbstractLogger {
			public array $records = [];


			// parameters are untyped to be compatible with psr/log 1, 2 and 3
			public function log($level, $message, array $context = []): void
			{
				$this->records[] = [$level, (string) $message, $context];
			}
		};
	}


	private function createFile(): File
	{
		$file = new File();
		$file->group = new Group();
		$file->group->name = 'structures';
		$file->name = '001.sql';
		return $file;
	}
}


(new PsrLogPrinterTest)->run();
