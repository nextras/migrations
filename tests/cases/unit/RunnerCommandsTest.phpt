<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Bridges\SymfonyConsole\ContinueCommand;
use Nextras\Migrations\Bridges\SymfonyConsole\ResetCommand;
use Nextras\Migrations\Bridges\SymfonyConsole\StatusCommand;
use Nextras\Migrations\Configurations\Configuration;
use Nextras\Migrations\Entities\Group;
use Symfony\Component\Console\Tester\CommandTester;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class RunnerCommandsTest extends Tester\TestCase
{
	private TestDriver $driver;

	private TestPrinter $printer;

	private TestExtensionHandler $handler;

	private Configuration $configuration;


	protected function setUp(): void
	{
		parent::setUp();

		mkdir(TEMP_DIR . '/structures');
		file_put_contents(TEMP_DIR . '/structures/001.sql', 'CREATE TABLE a;');
		file_put_contents(TEMP_DIR . '/structures/002.sql', 'CREATE TABLE b;');

		$group = new Group();
		$group->name = 'structures';
		$group->enabled = true;
		$group->directory = TEMP_DIR . '/structures';
		$group->dependencies = [];

		$this->driver = new TestDriver();
		$this->driver->addMigration('structures', '001.sql', md5('CREATE TABLE a;'));
		$this->printer = new TestPrinter();
		$this->handler = new TestExtensionHandler();
		$this->configuration = new Configuration([$group], ['sql' => $this->handler]);
	}


	public function testContinue(): void
	{
		$command = new ContinueCommand($this->driver, $this->configuration, $this->printer);
		Assert::same('migrations:continue', $command->getName());

		Assert::same(0, (new CommandTester($command))->execute([]));
		Assert::notContains('emptyDatabase', $this->driver->log);
		Assert::same(['structures/002.sql'], $this->handler->executed);
		Assert::same(['Nextras Migrations', 'CONTINUE', '1 migration needs to be executed.', '- structures/002.sql; 2 queries; XX s', 'OK'], $this->printer->lines);
	}


	public function testReset(): void
	{
		$command = new ResetCommand($this->driver, $this->configuration, $this->printer);
		Assert::same('migrations:reset', $command->getName());

		Assert::same(0, (new CommandTester($command))->execute([]));
		Assert::contains('emptyDatabase', $this->driver->log);
		Assert::same(['structures/001.sql', 'structures/002.sql'], $this->handler->executed);
		Assert::same('RESET', $this->printer->lines[1]);
	}


	public function testStatus(): void
	{
		$command = new StatusCommand($this->driver, $this->configuration, $this->printer);
		Assert::same('migrations:status', $command->getName());

		Assert::same(0, (new CommandTester($command))->execute([]));
		Assert::notContains('emptyDatabase', $this->driver->log);
		Assert::same([], $this->handler->executed);
		Assert::same(['Nextras Migrations', 'STATUS', '1 migration has been executed.', '1 migration needs to be executed:', '- structures/002.sql', 'OK'], $this->printer->lines);
	}
}


(new RunnerCommandsTest)->run();
