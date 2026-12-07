<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Mockery;
use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Extensions\SqlHandler;
use Nextras\Migrations\IDriver;
use Nextras\Migrations\LogicException;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class SqlHandlerTest extends Tester\TestCase
{
	public function testExecute(): void
	{
		$driver = Mockery::mock(IDriver::class);
		$driver->shouldReceive('loadFile')->once()->with('/migrations/001.sql')->andReturn(3);

		Assert::same(3, (new SqlHandler($driver))->execute($this->createFile('/migrations/001.sql')));
	}


	public function testEmptyFile(): void
	{
		$driver = Mockery::mock(IDriver::class);
		$driver->shouldReceive('loadFile')->once()->with('/migrations/001.sql')->andReturn(0);

		Assert::exception(
			fn() => (new SqlHandler($driver))->execute($this->createFile('/migrations/001.sql')),
			LogicException::class,
			'/migrations/001.sql is empty',
		);
	}


	protected function tearDown(): void
	{
		parent::tearDown();
		Mockery::close();
	}


	private function createFile(string $path): File
	{
		$file = new File();
		$file->path = $path;
		return $file;
	}
}


(new SqlHandlerTest)->run();
