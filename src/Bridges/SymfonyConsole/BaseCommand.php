<?php declare(strict_types = 1);

/**
 * This file is part of the Nextras community extensions of Nette Framework
 *
 * @license    New BSD License
 * @link       https://github.com/nextras/migrations
 */

namespace Nextras\Migrations\Bridges\SymfonyConsole;

use Nextras\Migrations\Engine\Runner;
use Nextras\Migrations\IConfiguration;
use Nextras\Migrations\IDriver;
use Nextras\Migrations\IPrinter;
use Nextras\Migrations\Printers\Console;
use Symfony\Component\Console\Command\Command;


abstract class BaseCommand extends Command
{
	protected IPrinter $printer;


	/**
	 * @param  Runner::TRANSACTIONS_*|null $transactions
	 */
	public function __construct(
		protected IDriver $driver,
		protected IConfiguration $config,
		?IPrinter $printer = null,
		protected ?string $transactions = null,
	)
	{
		$this->printer = $printer ?? new Console();
		parent::__construct();
	}


	/**
	 * @param  Runner::MODE_* $mode
	 */
	protected function runMigrations(string $mode, IConfiguration $config): int
	{
		$runner = new Runner($this->driver, $this->printer, $this->transactions);
		$runner->run($mode, $config);

		return 0;
	}
}
