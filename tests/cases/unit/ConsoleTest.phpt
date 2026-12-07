<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\Entities\Migration;
use Nextras\Migrations\LogicException;
use Nextras\Migrations\Printers\Console;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class ConsoleTest extends Tester\TestCase
{
	public function testOutput(): void
	{
		$printer = $this->createPrinter(useColors: false);

		Assert::same(
			"Nextras Migrations\n" .
			"CONTINUE\n" .
			"No migration needs to be executed.\n" .
			"1 migration needs to be executed.\n" .
			"2 migrations need to be executed.\n" .
			"- structures/001.sql; 3 queries; 0.123 s\n" .
			"OK\n" .
			"CREATE TABLE a;\n",
			$this->capture(function () use ($printer): void {
				$printer->printIntro('continue');
				$printer->printToExecute([]);
				$printer->printToExecute([$this->createFile()]);
				$printer->printToExecute([$this->createFile(), $this->createFile()]);
				$printer->printExecute($this->createFile(), 3, 0.1234);
				$printer->printDone();
				$printer->printSource('CREATE TABLE a;');
			}),
		);
	}


	public function testColoredOutput(): void
	{
		$printer = $this->createPrinter(useColors: true);

		Assert::same(
			"Nextras Migrations\n" .
			"\033[1;35mRESET\033[22;39m\n" .
			"- structures/001.sql; \033[1;36m3\033[22;39m queries; \033[1;36m0.123\033[22;39m s\n" .
			"\033[1;32mOK\033[22;39m\n",
			$this->capture(function () use ($printer): void {
				$printer->printIntro('reset');
				$printer->printExecute($this->createFile(), 3, 0.1234);
				$printer->printDone();
			}),
		);
	}


	public function testStatus(): void
	{
		$printer = $this->createPrinter(useColors: true);

		Assert::same(
			"No migration has been executed yet.\n" .
			"No migration needs to be executed.\n" .
			"1 migration has been executed.\n" .
			"1 migration needs to be executed:\n" .
			"\033[1;36m- structures/001.sql\033[22;39m\n" .
			"2 migrations have been executed.\n" .
			"2 migrations need to be executed:\n" .
			"\033[1;36m- structures/001.sql\033[22;39m\n" .
			"\033[1;36m- structures/001.sql\033[22;39m\n",
			$this->capture(function () use ($printer): void {
				$printer->printStatus([], []);
				$printer->printStatus([new Migration()], [$this->createFile()]);
				$printer->printStatus([new Migration(), new Migration()], [$this->createFile(), $this->createFile()]);
			}),
		);
	}


	public function testPrintError(): void
	{
		$printer = $this->createPrinter(useColors: true);
		$e = new LogicException('Something went wrong.');

		$output = $this->capture(function () use ($printer, $e): void {
			Assert::same($e, Assert::throws(fn() => $printer->printError($e), LogicException::class));
		});

		Assert::same("\033[1;31mERROR: Something went wrong.\033[22;39m\n", $output);
	}


	private function createPrinter(bool $useColors): Console
	{
		return new class ($useColors) extends Console {
			public function __construct(bool $useColors)
			{
				parent::__construct();
				$this->useColors = $useColors;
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


	private function capture(\Closure $callback): string
	{
		ob_start();
		try {
			$callback();
		} finally {
			$output = ob_get_clean();
		}
		return $output;
	}
}


(new ConsoleTest)->run();
