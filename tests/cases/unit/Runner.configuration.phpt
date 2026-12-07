<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Configurations\Configuration;
use Nextras\Migrations\Engine\Runner;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\LogicException;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class RunnerConfigurationTest extends Tester\TestCase
{
	private TestDriver $driver;

	private TestPrinter $printer;

	private Group $group;


	protected function setUp(): void
	{
		parent::setUp();

		mkdir(TEMP_DIR . '/structures');
		file_put_contents(TEMP_DIR . '/structures/001.sql', 'CREATE TABLE a;');
		file_put_contents(TEMP_DIR . '/structures/002.php', '<?php return 1;');

		$this->group = new Group();
		$this->group->name = 'structures';
		$this->group->enabled = true;
		$this->group->directory = TEMP_DIR . '/structures';
		$this->group->dependencies = [];

		$this->driver = new TestDriver();
		$this->printer = new TestPrinter();
	}


	public function testRunWithConfiguration(): void
	{
		$sqlHandler = new TestExtensionHandler();
		$phpHandler = new TestExtensionHandler();

		$runner = new Runner($this->driver, $this->printer);
		$runner->run(Runner::MODE_CONTINUE, new Configuration([$this->group], ['sql' => $sqlHandler, 'php' => $phpHandler]));

		Assert::same(['structures/001.sql'], $sqlHandler->executed);
		Assert::same(['structures/002.php'], $phpHandler->executed);
		Assert::same($sqlHandler, $runner->getExtension('sql'));
		Assert::same($phpHandler, $runner->getExtension('php'));
		Assert::same('OK', end($this->printer->lines));
	}


	public function testConfigurationExtendsAddedGroupsAndHandlers(): void
	{
		$sqlHandler = new TestExtensionHandler();
		$phpHandler = new TestExtensionHandler();

		$runner = new Runner($this->driver, $this->printer);
		$runner->addExtensionHandler('sql', $sqlHandler);
		$runner->addGroup($this->group);
		$runner->run(Runner::MODE_CONTINUE, new Configuration([], ['php' => $phpHandler]));

		Assert::same(['structures/001.sql'], $sqlHandler->executed);
		Assert::same(['structures/002.php'], $phpHandler->executed);
	}


	public function testDuplicateExtensionHandler(): void
	{
		$runner = new Runner($this->driver, $this->printer);
		$runner->addExtensionHandler('sql', new TestExtensionHandler());

		Assert::exception(
			fn() => $runner->addExtensionHandler('sql', new TestExtensionHandler()),
			LogicException::class,
			"Extension 'sql' has already been defined.",
		);

		Assert::exception(
			fn() => $runner->run(Runner::MODE_CONTINUE, new Configuration([], ['sql' => new TestExtensionHandler()])),
			LogicException::class,
			"Extension 'sql' has already been defined.",
		);
	}


	public function testUnknownExtension(): void
	{
		$runner = new Runner($this->driver, $this->printer);

		Assert::exception(
			fn() => $runner->getExtension('sql'),
			LogicException::class,
			"Extension 'sql' not found.",
		);
	}


	public function testFileWithoutExtensionHandler(): void
	{
		$runner = new Runner($this->driver, $this->printer);
		$runner->addGroup($this->group);
		$runner->addExtensionHandler('sql', new TestExtensionHandler());

		Assert::exception(
			fn() => $runner->run(Runner::MODE_CONTINUE),
			LogicException::class,
			'Finder: No extension matched "%a%/structures/002.php". Supported extensions are "sql".',
		);

		Assert::same('unlock', end($this->driver->log));
	}
}


(new RunnerConfigurationTest)->run();
