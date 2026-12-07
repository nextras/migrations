<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Extensions\PhpHandler;
use Nextras\Migrations\IOException;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class PhpHandlerTest extends Tester\TestCase
{
	public function testExecute(): void
	{
		$handler = new PhpHandler(['first' => 2]);
		Assert::same($handler, $handler->addParameter('second', 3));
		Assert::same(['first' => 2, 'second' => 3], $handler->getParameters());

		$file = $this->createFile('<?php return $first + $second;');
		Assert::same(5, $handler->execute($file));
	}


	public function testExecuteWithoutReturn(): void
	{
		// include returns 1 when the file does not return a value
		$file = $this->createFile('<?php $GLOBALS["phpHandlerTest"] = true;');
		Assert::same(1, (new PhpHandler())->execute($file));
		Assert::true($GLOBALS['phpHandlerTest']);
	}


	public function testExceptionIsPropagated(): void
	{
		$file = $this->createFile('<?php throw new \RuntimeException("migration failed");');

		Assert::exception(
			fn() => (new PhpHandler())->execute($file),
			\RuntimeException::class,
			'migration failed',
		);
	}


	public function testMissingFile(): void
	{
		$file = new File();
		$file->path = TEMP_DIR . '/missing.php';

		Assert::exception(
			fn() => (new PhpHandler())->execute($file),
			IOException::class,
			"Cannot include file '" . TEMP_DIR . "/missing.php'.",
		);
	}


	private function createFile(string $content): File
	{
		$file = new File();
		$file->path = TEMP_DIR . '/migration.php';
		file_put_contents($file->path, $content);
		return $file;
	}
}


(new PhpHandlerTest)->run();
