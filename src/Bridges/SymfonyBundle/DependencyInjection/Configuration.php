<?php declare(strict_types = 1);

/**
 * This file is part of the Nextras community extensions of Nette Framework
 *
 * @license    New BSD License
 * @link       https://github.com/nextras/migrations
 */

namespace Nextras\Migrations\Bridges\SymfonyBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;


class Configuration implements ConfigurationInterface
{
	public function getConfigTreeBuilder(): TreeBuilder
	{
		$treeBuilder = new TreeBuilder('nextras_migrations');
		$rootNode = $treeBuilder->getRootNode();

		$rootNode->children()
			->scalarNode('dir')
				->defaultValue('%kernel.project_dir%/migrations')
				->cannotBeEmpty()
				->end()
			->enumNode('dbal')
				->values(['dibi', 'doctrine', 'nette', 'nextras'])
				->defaultValue('doctrine')
				->cannotBeEmpty()
				->end()
			->enumNode('driver')
				->values(['mysql', 'pgsql', 'sqlite'])
				->isRequired()
				->cannotBeEmpty()
				->end()
			->arrayNode('extra_schemas')
				->performNoDeepMerging()
				->scalarPrototype()
					->validate()
						->ifTrue(fn(mixed $schema): bool => !is_string($schema) || $schema === '')
						->thenInvalid('Schema name must be a non-empty string, %s given.')
						->end()
					->end()
				->end()
			->enumNode('printer')
				->values(['console', 'psrLog'])
				->defaultValue('console')
				->cannotBeEmpty()
				->end()
			->scalarNode('diff_generator')
				->defaultValue('doctrine')
				->end()
			->booleanNode('with_dummy_data')
				->defaultFalse()
				->end()
			->arrayNode('php_params')
				->variablePrototype()
					->end()
				->end()
			->scalarNode('ignored_queries_file')
				->defaultNull()
				->end()
			->enumNode('transactions')
				->values([null, 'perRun', 'perMigration', 'none'])
				->defaultNull()
				->end()
			->end();

		$rootNode
			->validate()
				->ifTrue(fn(array $config): bool => $config['extra_schemas'] !== [] && $config['driver'] !== 'pgsql')
				->thenInvalid('Option "extra_schemas" is supported only by the "pgsql" driver.')
				->end();

		return $treeBuilder;
	}
}
