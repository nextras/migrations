<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Nette;
use Nextras;
use Symfony;
use Tester\Assert;
use Tester\Environment;
use Tester\TestCase;

require __DIR__ . '/../../../bootstrap.php';


class MigrationsExtensionTest extends TestCase
{
	/**
	 * @dataProvider provideCommandsData
	 */
	public function testCommands(string $config): void
	{
		$dic = $this->createContainer($config);

		Assert::type(Nextras\Migrations\Drivers\MySqlDriver::class, $dic->getByType(Nextras\Migrations\IDriver::class));
		Assert::count(4, $dic->findByType(Symfony\Component\Console\Command\Command::class));
		Assert::count(4, $dic->findByTag('kdyby.console.command'));
	}


	public function provideCommandsData(): array
	{
		return [
			['configA'],
			['configB'],
			['configC'],
			['configD'],
			['configE'],
			['configF'],
		];
	}


	public function testSqliteDriver(): void
	{
		$dic = $this->createContainer('sqlite');

		Assert::type(Nextras\Migrations\Drivers\SqliteDriver::class, $dic->getByType(Nextras\Migrations\IDriver::class));
		Assert::count(4, $dic->findByType(Symfony\Component\Console\Command\Command::class));
	}


	public function testPgSqlExtraSchemas(): void
	{
		$dic = $this->createContainer('extraSchemas');

		$driver = $dic->getByType(Nextras\Migrations\IDriver::class);
		Assert::type(Nextras\Migrations\Drivers\PgSqlDriver::class, $driver);
		Assert::same(['accounting', 'audit'], (fn() => $this->extraSchemas)->call($driver));
	}


	/**
	 * @dataProvider provideInvalidExtraSchemasData
	 */
	public function testInvalidExtraSchemas(string $config, string $message): void
	{
		Assert::exception(
			fn() => $this->createContainer($config),
			Nextras\Migrations\LogicException::class,
			$message,
		);
	}


	public function provideInvalidExtraSchemasData(): array
	{
		return [
			['extraSchemas.invalidDriver', "Option 'extraSchemas' requires 'driver: pgsql'. If you configure the driver yourself, pass the schemas to its constructor."],
			['extraSchemas.emptyName', "Option 'extraSchemas' must not contain an empty schema name."],
		];
	}


	public function testTransactions(): void
	{
		$dic = $this->createContainer('transactions');

		$commands = $dic->findByType(Symfony\Component\Console\Command\Command::class);
		Assert::count(4, $commands);
		foreach ($commands as $name) {
			$command = $dic->getService($name);
			Assert::same(Nextras\Migrations\Engine\Runner::TRANSACTIONS_PER_MIGRATION, (fn() => $this->transactions)->call($command));
		}

		Assert::exception(
			fn() => $this->createContainer('transactions.invalid'),
			Nextras\Migrations\LogicException::class,
			"Invalid transactions value 'perEverything', expected perRun, perMigration or none.",
		);
	}


	/**
	 * @dataProvider provideDiffGeneratorData
	 */
	public function testDoctrineDiffGenerator(string $config): void
	{
		$dic = $this->createContainer($config);

		$configuration = $dic->getByType(Nextras\Migrations\IConfiguration::class);
		Assert::type(Nextras\Migrations\Configurations\Configuration::class, $configuration);

		$groups = $configuration->getGroups();
		Assert::count(3, $groups);
		Assert::type(Nextras\Migrations\Bridges\DoctrineOrm\StructureDiffGenerator::class, $groups[0]->generator);
		Assert::null($groups[1]->generator);
		Assert::null($groups[2]->generator);
	}


	public function provideDiffGeneratorData(): array
	{
		return [
			['diffGenerator.configA'],
			['diffGenerator.configB'],
		];
	}


	public function testDynamicContainerParameters(): void
	{
		$container = $this->createContainer('dynamicParameters', [
			'rootDir' => '__rootDir__',
		]);

		$config = $container->getService('migrations.configuration');
		$groups = $config->getGroups();
		Assert::same('__rootDir__/migrations/structures', $groups[0]->directory);
		Assert::same('__rootDir__/migrations/basic-data', $groups[1]->directory);
		Assert::same('__rootDir__/migrations/dummy-data', $groups[2]->directory);
	}


	public function testDynamicContainerParameterAsWholeDir(): void
	{
		$container = $this->createContainer('dynamicParameters.bareDir', [
			'migrationsDir' => '__migrationsDir__',
		]);

		$config = $container->getService('migrations.configuration');
		$groups = $config->getGroups();
		Assert::same('__migrationsDir__/structures', $groups[0]->directory);
		Assert::same('__migrationsDir__/basic-data', $groups[1]->directory);
		Assert::same('__migrationsDir__/dummy-data', $groups[2]->directory);
	}


	public function testDynamicContainerParametersInGroups(): void
	{
		$container = $this->createContainer('dynamicParameters.groups', [
			'rootDir' => '__rootDir__',
			'structuresDir' => '__structuresDir__',
		]);

		$config = $container->getService('migrations.configuration');
		$groups = $config->getGroups();
		Assert::count(2, $groups);
		Assert::same('structures', $groups[0]->name);
		Assert::same('__structuresDir__', $groups[0]->directory);
		Assert::same('basic-data', $groups[1]->name);
		Assert::same('__rootDir__/basic-data', $groups[1]->directory);
	}


	public function testOptionsAsService(): void
	{
		$container = $this->createContainer('optionsAsService');

		Assert::same(
			$container->getService('dibiAdapter'),
			$container->getService('migrations.dbal')
		);
	}


	public function testOptions(): void
	{
		if (!interface_exists(\Psr\Log\LoggerInterface::class)) {
			Environment::skip('psr/log is not installed.');
		}

		$container = $this->createContainer('options');

		Assert::type(Nextras\Migrations\Bridges\PsrLog\PsrLogPrinter::class, $container->getByType(Nextras\Migrations\IPrinter::class));
		Assert::same(['foo' => 'bar'], $container->getService('migrations.extensionHandler.php')->getParameters());

		$configuration = $container->getService('migrations.configuration');
		$groups = $configuration->getGroups();
		Assert::same(['structures', 'basic-data', 'dummy-data'], array_map(fn(Nextras\Migrations\Entities\Group $group): string => $group->name, $groups));
		Assert::true($groups[2]->enabled);
		Assert::same(['sql', 'php'], array_keys($configuration->getExtensionHandlers()));
	}


	/**
	 * @dataProvider providePrinterData
	 */
	public function testPrinter(string $config): void
	{
		$container = $this->createContainer($config);

		$command = $container->getByType(Nextras\Migrations\Bridges\SymfonyConsole\ContinueCommand::class);
		Assert::type(Nextras\Migrations\Printers\DevNull::class, (fn() => $this->printer)->call($command));
	}


	public function providePrinterData(): array
	{
		return [
			['printer.autowired'],
			['printer.service'],
			['printer.statement'],
		];
	}


	/**
	 * @dataProvider provideInvalidOptionData
	 */
	public function testInvalidOption(string $config, string $message): void
	{
		Assert::exception(
			fn() => $this->createContainer($config),
			Nextras\Migrations\LogicException::class,
			$message,
		);
	}


	public function provideInvalidOptionData(): array
	{
		return [
			['invalid.dbal', 'Invalid dbal value'],
			['invalid.driver', 'Invalid driver value.'],
			['invalid.printer', 'Invalid printer value'],
		];
	}


	public function testMultipleRegistrations(): void
	{
		$container = $this->createContainer('multipleRegistrations');

		$configA = $container->getService('migrationsA.configuration');
		$configB = $container->getService('migrationsB.configuration');

		Assert::notSame($configA, $configB);
		Assert::count(3, $configA->getGroups());
		Assert::count(3, $configB->getGroups());
	}


	protected function createContainer(string $config, ?array $dynamicParameters = null): Nette\DI\Container
	{
		$options = parse_ini_file(__DIR__ . '/../../../drivers.ini', true)['mysql'];

		$dibiConfig = [
			'host' => $options['host'],
			'username' => $options['username'],
			'password' => $options['password'],
			'database' => $options['database'],
			'driver' => 'mysqli',
		];

		$doctrineConfig = [
			'host' => $options['host'],
			'user' => $options['username'],
			'password' => $options['password'],
			'dbname' => $options['database'],
			'driver' => 'pdo_mysql',
		];

		$loader = new Nette\DI\ContainerLoader(TEMP_DIR);
		$key = __FILE__ . ':' . __LINE__ . ':' . $config;
		$className = $loader->load(
			function (Nette\DI\Compiler $compiler) use ($config, $dibiConfig, $doctrineConfig, $dynamicParameters) {
				$compiler->addExtension('extensions', new Nette\DI\Extensions\ExtensionsExtension());
				$compiler->addConfig([
					'parameters' => [
						'dibiConfig' => $dibiConfig,
						'doctrineConfig' => $doctrineConfig,
						'doctrineDir' => __DIR__ . '/../../../fixtures/doctrine',
					]
				]);
				$compiler->loadConfig(__DIR__ . "/MigrationsExtension.$config.neon");
				if ($dynamicParameters !== null) {
					$compiler->setDynamicParameterNames(array_keys($dynamicParameters));
				}
			},
			$key
		);

		return new $className($dynamicParameters ?: []);
	}
}

(new MigrationsExtensionTest)->run();
