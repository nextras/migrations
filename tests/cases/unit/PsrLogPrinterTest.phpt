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
}


(new PsrLogPrinterTest)->run();
