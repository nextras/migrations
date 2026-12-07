<?php declare(strict_types = 1);

/**
 * @testCase
 * @dataProvider ../../../dbals.ini
 */

namespace NextrasTests\Migrations;

use Doctrine\DBAL\Connection;
use Nextras\Migrations\Bridges\SymfonyBundle\DependencyInjection\Configuration;
use Nextras\Migrations\Bridges\SymfonyBundle\DependencyInjection\NextrasMigrationsExtension;
use Nextras\Migrations\Drivers\PgSqlDriver;
use Nextras\Migrations\IDbal;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\KernelInterface;
use Tester\Assert;
use Tester\Environment;
use Tester\TestCase;


require __DIR__ . '/../../../bootstrap.php';


class SymfonyBundleTest extends TestCase
{
	private const EXTRA_SCHEMA = 'nextras_migrations_extra';

	private KernelInterface $symfonyKernel;

	private string $driver;


	protected function setUp(): void
	{
		parent::setUp();

		Environment::lock(__CLASS__, __DIR__ . '/../../../temp');

		$options = Environment::loadData();
		$this->driver = $options['driver'];
		$driversConfig = parse_ini_file(__DIR__ . '/../../../drivers.ini', true);
		$dbalOptions = $driversConfig[$options['driver']];

		if ($options['driver'] === 'sqlite') {
			$this->symfonyKernel = new TestSymfonyKernel(__DIR__ . '/SymfonyBundleTest.sqlite.yaml', [
				'doctrine_dbal_path' => TEMP_DIR . '/symfony-bundle.sqlite',
				'nextras_migrations_driver' => $options['driver'],
				'nextras_migrations_dir' => __DIR__ . "/../../../fixtures/$options[driver]",
			]);
			return;
		}

		$doctrineDriver = $options['driver'] === 'mysql' ? 'pdo_mysql' : 'pdo_pgsql';
		$serverVersion = $options['driver'] === 'mysql' ? '5.6' : '9.6';

		$this->symfonyKernel = new TestSymfonyKernel(__DIR__ . '/SymfonyBundleTest.yaml', [
			'doctrine_dbal_driver' => $doctrineDriver,
			'doctrine_dbal_host' => $dbalOptions['host'],
			'doctrine_dbal_database' => $dbalOptions['database'],
			'doctrine_dbal_username' => $dbalOptions['username'],
			'doctrine_dbal_password' => $dbalOptions['password'],
			'doctrine_dbal_server_version' => $serverVersion,
			'nextras_migrations_driver' => $options['driver'],
			'nextras_migrations_dir' => __DIR__ . "/../../../fixtures/$options[driver]",
			'nextras_migrations_extra_schemas' => $options['driver'] === 'pgsql' ? [self::EXTRA_SCHEMA] : [],
		]);
	}


	protected function tearDown(): void
	{
		if ($this->driver === 'pgsql') {
			$this->getConnection()->executeStatement('DROP SCHEMA IF EXISTS "' . self::EXTRA_SCHEMA . '" CASCADE');
		}

		parent::tearDown();
	}


	public function testMigrationsReset(): void
	{
		$application = new Application($this->symfonyKernel);

		$command = $application->find('migrations:reset');
		$commandTester = new CommandTester($command);
		Assert::same(0, $commandTester->execute([]));
	}


	public function testMigrationsContinue(): void
	{
		$application = new Application($this->symfonyKernel);

		$command = $application->find('migrations:continue');
		$commandTester = new CommandTester($command);
		Assert::same(0, $commandTester->execute([]));
	}


	public function testMigrationsStatus(): void
	{
		$application = new Application($this->symfonyKernel);

		$command = $application->find('migrations:status');
		$commandTester = new CommandTester($command);
		Assert::same(0, $commandTester->execute([]));
	}


	public function testMigrationsResetEmptiesExtraSchemas(): void
	{
		if ($this->driver !== 'pgsql') {
			Environment::skip('PostgreSQL only.');
		}

		$connection = $this->getConnection();
		$connection->executeStatement('DROP SCHEMA IF EXISTS "' . self::EXTRA_SCHEMA . '" CASCADE'); // left over from a killed run
		$connection->executeStatement('CREATE SCHEMA "' . self::EXTRA_SCHEMA . '"');
		$connection->executeStatement('CREATE TABLE "' . self::EXTRA_SCHEMA . '"."roles" ("id" int)');

		$application = new Application($this->symfonyKernel);

		$command = $application->find('migrations:reset');
		$commandTester = new CommandTester($command);
		Assert::same(0, $commandTester->execute([]));

		$schemas = $connection->fetchFirstColumn("SELECT schema_name FROM information_schema.schemata WHERE schema_name = '" . self::EXTRA_SCHEMA . "'");
		$tables = $connection->fetchFirstColumn("SELECT table_name FROM information_schema.tables WHERE table_schema = '" . self::EXTRA_SCHEMA . "'");
		Assert::same([self::EXTRA_SCHEMA], $schemas);
		Assert::same([], $tables);
	}


	/**
	 * @dataProvider provideInvalidExtraSchemasData
	 */
	public function testInvalidExtraSchemas(array $config, string $message): void
	{
		Assert::exception(
			fn() => (new Processor())->processConfiguration(new Configuration(), [$config]),
			InvalidConfigurationException::class,
			$message,
		);
	}


	public function provideInvalidExtraSchemasData(): array
	{
		return [
			[
				['driver' => 'mysql', 'extra_schemas' => ['accounting']],
				'Invalid configuration for path "nextras_migrations": Option "extra_schemas" is supported only by the "pgsql" driver.',
			],
			[
				['driver' => 'pgsql', 'extra_schemas' => [null]],
				'Invalid configuration for path "nextras_migrations.extra_schemas.%a%": Schema name must be a non-empty string, null given.',
			],
			[
				['driver' => 'pgsql', 'extra_schemas' => ['']],
				'Invalid configuration for path "nextras_migrations.extra_schemas.%a%": Schema name must be a non-empty string, "" given.',
			],
		];
	}


	public function testLaterConfigReplacesExtraSchemas(): void
	{
		$config = (new Processor())->processConfiguration(new Configuration(), [
			['driver' => 'pgsql', 'extra_schemas' => ['accounting', 'audit']],
			['extra_schemas' => ['billing']],
		]);

		Assert::same(['billing'], $config['extra_schemas']);
	}


	public function testExtraSchemasKeepDriverDefaults(): void
	{
		$container = new ContainerBuilder();
		(new CustomDriverExtension())->load([['driver' => 'pgsql', 'extra_schemas' => ['accounting']]], $container);

		$arguments = $container->getDefinition('nextras_migrations.driver')->getArguments();
		unset($arguments['$dbal']);
		Assert::same([
			'$tableName' => 'custom_migrations',
			'$schema' => 'custom',
			'$extraSchemas' => ['accounting'],
		], $arguments);
	}


	private function getConnection(): Connection
	{
		$this->symfonyKernel->boot();
		return $this->symfonyKernel->getContainer()->get('doctrine')->getConnection();
	}
}


class CustomPgSqlDriver extends PgSqlDriver
{
	public function __construct(IDbal $dbal, string $tableName = 'custom_migrations', string $schema = 'custom', array $extraSchemas = [])
	{
		parent::__construct($dbal, $tableName, $schema, $extraSchemas);
	}
}


class CustomDriverExtension extends NextrasMigrationsExtension
{
	protected array $drivers = [
		'pgsql' => CustomPgSqlDriver::class,
	];
}


(new SymfonyBundleTest)->run();
