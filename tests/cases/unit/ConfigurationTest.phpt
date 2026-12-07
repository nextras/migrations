<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Mockery;
use Nextras\Migrations\Configurations\Configuration;
use Nextras\Migrations\Configurations\DefaultConfiguration;
use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\Extensions\PhpHandler;
use Nextras\Migrations\Extensions\SqlHandler;
use Nextras\Migrations\IDiffGenerator;
use Nextras\Migrations\IDriver;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class ConfigurationTest extends Tester\TestCase
{
	public function testConfiguration(): void
	{
		$group = new Group();
		$handler = new PhpHandler();

		$configuration = new Configuration([$group], ['php' => $handler]);
		Assert::same([$group], $configuration->getGroups());
		Assert::same(['php' => $handler], $configuration->getExtensionHandlers());
	}


	public function testDefaultConfigurationGroups(): void
	{
		$structuresGenerator = Mockery::mock(IDiffGenerator::class);
		$dummyDataGenerator = Mockery::mock(IDiffGenerator::class);

		$configuration = new DefaultConfiguration('/migrations', Mockery::mock(IDriver::class));
		$configuration->setStructureDiffGenerator($structuresGenerator);
		$configuration->setDummyDataDiffGenerator($dummyDataGenerator);

		$groups = $configuration->getGroups();
		Assert::same([
			['structures', true, '/migrations/structures', [], $structuresGenerator],
			['basic-data', true, '/migrations/basic-data', ['structures'], null],
			['dummy-data', true, '/migrations/dummy-data', ['structures', 'basic-data'], $dummyDataGenerator],
		], array_map(fn(Group $group): array => [$group->name, $group->enabled, $group->directory, $group->dependencies, $group->generator], $groups));

		Assert::same($groups, $configuration->getGroups());
	}


	public function testDefaultConfigurationWithoutDummyData(): void
	{
		$configuration = new DefaultConfiguration('/migrations', Mockery::mock(IDriver::class), withDummyData: false);

		$groups = $configuration->getGroups();
		Assert::same(['structures', 'basic-data', 'dummy-data'], array_map(fn(Group $group): string => $group->name, $groups));
		Assert::true($groups[0]->enabled);
		Assert::true($groups[1]->enabled);
		Assert::false($groups[2]->enabled);
	}


	public function testDefaultConfigurationExtensionHandlers(): void
	{
		$driver = Mockery::mock(IDriver::class);
		$driver->shouldReceive('loadFile')->once()->with('/migrations/structures/001.sql')->andReturn(2);

		$configuration = new DefaultConfiguration('/migrations', $driver, phpParams: ['foo' => 'bar']);

		$handlers = $configuration->getExtensionHandlers();
		Assert::same(['sql', 'php'], array_keys($handlers));
		Assert::type(SqlHandler::class, $handlers['sql']);
		Assert::type(PhpHandler::class, $handlers['php']);
		Assert::same(['foo' => 'bar'], $handlers['php']->getParameters());
		Assert::same($handlers, $configuration->getExtensionHandlers());

		$file = new File();
		$file->path = '/migrations/structures/001.sql';
		Assert::same(2, $handlers['sql']->execute($file)); // SQL files are loaded by the driver
	}


	protected function tearDown(): void
	{
		parent::tearDown();
		Mockery::close();
	}
}


(new ConfigurationTest)->run();
