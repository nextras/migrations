<?php declare(strict_types = 1);

/**
 * This file is part of the Nextras community extensions of Nette Framework
 *
 * @license    New BSD License
 * @link       https://github.com/nextras/migrations
 */

namespace Nextras\Migrations\Bridges\SymfonyBundle\DependencyInjection;

use Nextras;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;


class NextrasMigrationsExtension extends Extension
{
	/** @var array<string, class-string> */
	protected array $dbals = [
		'dibi' => Nextras\Migrations\Bridges\Dibi\DibiAdapter::class,
		'doctrine' => Nextras\Migrations\Bridges\DoctrineDbal\DoctrineAdapter::class,
		'nette' => Nextras\Migrations\Bridges\NetteDatabase\NetteAdapter::class,
		'nextras' => Nextras\Migrations\Bridges\NextrasDbal\NextrasAdapter::class,
	];

	/** @var array<string, class-string> */
	protected array $drivers = [
		'mysql' => Nextras\Migrations\Drivers\MySqlDriver::class,
		'pgsql' => Nextras\Migrations\Drivers\PgSqlDriver::class,
		'sqlite' => Nextras\Migrations\Drivers\SqliteDriver::class,
	];

	/** @var array<string, class-string> */
	protected array $printers = [
		'console' => Nextras\Migrations\Printers\Console::class,
		'psrLog' => Nextras\Migrations\Bridges\PsrLog\PsrLogPrinter::class,
	];


	public function load(array $configs, ContainerBuilder $container): void
	{
		$config = $this->processConfiguration(new Configuration(), $configs);

		$dbalAlias = $config['dbal'];
		$dbalDefinition = new Definition($this->dbals[$dbalAlias]);
		$dbalDefinition->setAutowired(true);

		$driverAlias = $config['driver'];
		$driverDefinition = new Definition($this->drivers[$driverAlias]);
		$driverDefinition->setArgument('$dbal', $dbalDefinition);

		if ($config['extra_schemas'] !== []) {
			// pass the default values of the skipped arguments, Symfony would otherwise resolve them to PHP named arguments
			// which breaks when the pass processes the same definition again as an inline argument of other services
			foreach ((new \ReflectionMethod($this->drivers[$driverAlias], '__construct'))->getParameters() as $parameter) {
				if ($parameter->getName() === 'extraSchemas') {
					break;

				} elseif ($parameter->isDefaultValueAvailable()) {
					$driverDefinition->setArgument('$' . $parameter->getName(), $parameter->getDefaultValue());
				}
			}

			$driverDefinition->setArgument('$extraSchemas', $config['extra_schemas']);
		}

		$printerAlias = $config['printer'];
		$printerDefinition = new Definition($this->printers[$printerAlias]);
		$printerDefinition->setAutowired(true);

		$container->addDefinitions([
			'nextras_migrations.dbal' => $dbalDefinition,
			'nextras_migrations.driver' => $driverDefinition,
			'nextras_migrations.printer' => $printerDefinition,
		]);

		$container->addAliases([
			Nextras\Migrations\IDbal::class => 'nextras_migrations.dbal',
			Nextras\Migrations\IDriver::class => 'nextras_migrations.driver',
			Nextras\Migrations\IPrinter::class => 'nextras_migrations.printer',
		]);

		if ($config['diff_generator'] === 'doctrine') {
			$structureDiffGeneratorDefinition = new Definition(Nextras\Migrations\Bridges\DoctrineOrm\StructureDiffGenerator::class);
			$structureDiffGeneratorDefinition->setAutowired(true);
			$structureDiffGeneratorDefinition->setArgument('$ignoredQueriesFile', $config['ignored_queries_file']);

		} else {
			$structureDiffGeneratorDefinition = null;
		}

		foreach ($config['php_params'] as $phpParamKey => $phpParamValue) {
			if (is_string($phpParamValue) && strlen($phpParamValue) > 1 && $phpParamValue[0] === '@') {
				$serviceName = substr($phpParamValue, 1);
				$config['php_params'][$phpParamKey] = $container->getDefinition($serviceName);
			}
		}

		$configurationDefinition = new Definition(Nextras\Migrations\Configurations\DefaultConfiguration::class);
		$configurationDefinition->setArguments([$config['dir'], $driverDefinition, $config['with_dummy_data'], $config['php_params']]);
		$configurationDefinition->addMethodCall('setStructureDiffGenerator', [$structureDiffGeneratorDefinition]);

		$continueCommandDefinition = new Definition(Nextras\Migrations\Bridges\SymfonyConsole\ContinueCommand::class);
		$continueCommandDefinition->setArguments([$driverDefinition, $configurationDefinition, $printerDefinition, $config['transactions']]);
		$continueCommandDefinition->addTag('console.command');

		$createCommandDefinition = new Definition(Nextras\Migrations\Bridges\SymfonyConsole\CreateCommand::class);
		$createCommandDefinition->setArguments([$driverDefinition, $configurationDefinition, $printerDefinition, $config['transactions']]);
		$createCommandDefinition->addTag('console.command');

		$resetCommandDefinition = new Definition(Nextras\Migrations\Bridges\SymfonyConsole\ResetCommand::class);
		$resetCommandDefinition->setArguments([$driverDefinition, $configurationDefinition, $printerDefinition, $config['transactions']]);
		$resetCommandDefinition->addTag('console.command');

		$statusCommandDefinition = new Definition(Nextras\Migrations\Bridges\SymfonyConsole\StatusCommand::class);
		$statusCommandDefinition->setArguments([$driverDefinition, $configurationDefinition, $printerDefinition, $config['transactions']]);
		$statusCommandDefinition->addTag('console.command');

		$container->addDefinitions([
			'nextras_migrations.configuration' => $configurationDefinition,
			'nextras_migrations.continue_command' => $continueCommandDefinition,
			'nextras_migrations.create_command' => $createCommandDefinition,
			'nextras_migrations.reset_command' => $resetCommandDefinition,
			'nextras_migrations.status_command' => $statusCommandDefinition,
		]);

		$container->addAliases([
			Nextras\Migrations\IConfiguration::class => 'nextras_migrations.configuration',
		]);

		if ($structureDiffGeneratorDefinition) {
			$container->addDefinitions([
				'nextras_migrations.structure_diff_generator' => $structureDiffGeneratorDefinition,
			]);
		}
	}
}
