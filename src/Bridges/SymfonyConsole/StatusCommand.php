<?php declare(strict_types = 1);

/**
 * This file is part of the Nextras community extensions of Nette Framework
 *
 * @license    New BSD License
 * @link       https://github.com/nextras/migrations
 */

namespace Nextras\Migrations\Bridges\SymfonyConsole;

use Nextras\Migrations\Engine\Runner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'migrations:status', description: 'Shows which migrations need to be executed')]
class StatusCommand extends BaseCommand
{
	protected function configure(): void
	{
		$this->setHelp('Checks executed migrations against migration files and lists new migrations. Fails if migrations:continue would fail. No migration is executed.');
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		return $this->runMigrations(Runner::MODE_STATUS, $this->config);
	}
}
