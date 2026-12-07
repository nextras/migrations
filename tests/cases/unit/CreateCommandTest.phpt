<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations\Bridges\SymfonyConsole;

use Nextras;
use Nextras\Migrations\Bridges\SymfonyConsole\CreateCommand;
use Nextras\Migrations\Configurations\Configuration;
use Nextras\Migrations\Configurations\DefaultConfiguration;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\IDiffGenerator;
use Mockery;
use Symfony\Component\Console\Tester\CommandTester;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class CreateCommandTest extends Tester\TestCase
{
	public function testTypeArgDescription(): void
	{
		$driver = Mockery::mock(Nextras\Migrations\IDriver::class);
		$config = new DefaultConfiguration('migrations', $driver);

		$command = new CreateCommand($driver, $config);
		$description = $command->getDefinition()->getArgument('type')->getDescription();
		Assert::same('b(asic-data), d(ummy-data) or s(tructures)', $description);
	}


	public function testTypeArgDescriptionWithSingleGroup(): void
	{
		$command = $this->createCommand([$this->createGroup('structures')]);
		$description = $command->getDefinition()->getArgument('type')->getDescription();
		Assert::same('s(tructures)', $description);
	}


	public function testTypeArgDescriptionWithCommonPrefix(): void
	{
		$command = $this->createCommand([$this->createGroup('structures'), $this->createGroup('seeds'), $this->createGroup('basic-data')]);
		$description = $command->getDefinition()->getArgument('type')->getDescription();
		Assert::same('b(asic-data), se(eds) or st(ructures)', $description);
	}


	public function testTypeArgDescriptionWithPrefixGroups(): void
	{
		// single-character names, names that are a prefix of another name and names differing only in the last character
		$groupNames = ['a', 'abc', 'abd', 'data', 'data-extra'];
		$command = $this->createCommand(array_map(fn(string $name): Group => $this->createGroup($name), $groupNames));
		$description = $command->getDefinition()->getArgument('type')->getDescription();
		Assert::same('a, abc, abd, data or data-(extra)', $description);

		// each listed abbreviation selects its group
		$commandTester = new CommandTester($command);
		foreach (preg_split('~, | or ~', $description) as $i => $option) {
			$commandTester->execute(['type' => strstr($option, '(', true) ?: $option, 'label' => 'label']);
			Assert::same(TEMP_DIR . "/$groupNames[$i]", dirname($this->getCreatedPath($commandTester)));
		}
	}


	public function testTypeArgDescriptionWithoutGroups(): void
	{
		$command = $this->createCommand([]);
		$description = $command->getDefinition()->getArgument('type')->getDescription();
		Assert::same('', $description);
	}


	public function testCreate(): void
	{
		$commandTester = new CommandTester($this->createDefaultCommand());
		Assert::same(0, $commandTester->execute(['type' => 's', 'label' => 'create-users']));

		$path = $this->getCreatedPath($commandTester);
		Assert::match(TEMP_DIR . '/migrations/structures/%d%-%d%-%d%-%d%-create-users.sql', $path);
		Assert::same(date('Y-m-d'), substr(basename($path), 0, 10));
		Assert::same('', file_get_contents($path));
		Assert::false(is_file("$path.tmp"));
	}


	/**
	 * @dataProvider provideGroupData
	 */
	public function testGroup(string $type, string $expectedDirectory): void
	{
		$commandTester = new CommandTester($this->createDefaultCommand());
		$commandTester->execute(['type' => $type, 'label' => 'label']);

		Assert::same(TEMP_DIR . "/migrations/$expectedDirectory", dirname($this->getCreatedPath($commandTester)));
	}


	public function provideGroupData(): array
	{
		return [
			['s', 'structures'],
			['struct', 'structures'],
			['structures', 'structures'],
			['b', 'basic-data'],
			['b-d', 'basic-data'],
			['basic-data', 'basic-data'],
			['d', 'dummy-data'],
			['du-d', 'dummy-data'],
		];
	}


	public function testAmbiguousType(): void
	{
		$command = $this->createCommand([$this->createGroup('structures'), $this->createGroup('seeds')]);

		Assert::exception(
			fn() => (new CommandTester($command))->execute(['type' => 's', 'label' => 'label']),
			Nextras\Migrations\LogicException::class,
			"Type 's' is ambiguous.\nDid you mean one of these?\n  - structures\n  - seeds\n",
		);
	}


	public function testUnknownType(): void
	{
		Assert::exception(
			fn() => (new CommandTester($this->createDefaultCommand()))->execute(['type' => 'x', 'label' => 'label']),
			Nextras\Migrations\LogicException::class,
			"Unknown type 'x' given, expected one of b(asic-data), d(ummy-data) or s(tructures).",
		);
	}


	/**
	 * @dataProvider provideLabelData
	 */
	public function testLabel(string $label, string $expectedName): void
	{
		$commandTester = new CommandTester($this->createCommand([$this->createGroup('structures')]));
		$commandTester->execute(['type' => 's', 'label' => $label]);

		Assert::match("%d%-%d%-%d%-%d%-$expectedName", basename($this->getCreatedPath($commandTester)));
	}


	public function provideLabelData(): array
	{
		return [
			['create-users', 'create-users.sql'],
			['Create.Users-2', 'create.users-2.sql'],
		];
	}


	public function testWebalizedLabel(): void
	{
		if (!extension_loaded('intl')) {
			Tester\Environment::skip('Nette\Utils\Strings::webalize() triggers a notice without ext-intl.');
		}

		$commandTester = new CommandTester($this->createCommand([$this->createGroup('structures')]));

		$commandTester->execute(['type' => 's', 'label' => 'Create Users!']);
		Assert::match('%d%-%d%-%d%-%d%-create-users.sql', basename($this->getCreatedPath($commandTester)));

		$commandTester->execute(['type' => 's', 'label' => 'Přidat uživatele']);
		Assert::match('%d%-%d%-%d%-%d%-pridat-uzivatele.sql', basename($this->getCreatedPath($commandTester)));
	}


	public function testYearDirectory(): void
	{
		mkdir(TEMP_DIR . '/structures/2015', recursive: true);

		$commandTester = new CommandTester($this->createCommand([$this->createGroup('structures')]));
		$commandTester->execute(['type' => 's', 'label' => 'label']);

		Assert::same(TEMP_DIR . '/structures/' . date('Y'), dirname($this->getCreatedPath($commandTester)));
	}


	public function testYearAndMonthDirectory(): void
	{
		mkdir(TEMP_DIR . '/structures/2015/03', recursive: true);

		$commandTester = new CommandTester($this->createCommand([$this->createGroup('structures')]));
		$commandTester->execute(['type' => 's', 'label' => 'label']);

		Assert::same(TEMP_DIR . '/structures/' . date('Y/m'), dirname($this->getCreatedPath($commandTester)));
	}


	/**
	 * Finder skips hidden directories, so they must not count as year or month directories.
	 * Hidden names sort before digits, which made them the first subdirectory found.
	 *
	 * @dataProvider provideNonNumericSubdirectoryData
	 */
	public function testNonNumericSubdirectory(array $existingDirectories, string $expectedDirectory): void
	{
		Tester\Helpers::purge(TEMP_DIR . '/structures'); // data sets run in one process
		foreach ($existingDirectories as $existingDirectory) {
			mkdir(TEMP_DIR . "/structures/$existingDirectory", recursive: true);
		}

		$commandTester = new CommandTester($this->createCommand([$this->createGroup('structures')]));
		$commandTester->execute(['type' => 's', 'label' => 'label']);

		Assert::same(TEMP_DIR . '/structures' . date($expectedDirectory), dirname($this->getCreatedPath($commandTester)));
	}


	public function provideNonNumericSubdirectoryData(): array
	{
		return [
			[['.archive'], ''],
			[['.archive/01', '2015'], '/Y'],
			[['.archive', '2015/03'], '/Y/m'],
			[['2015/.archive'], '/Y'],
		];
	}


	public function testContentSource(): void
	{
		$generator = Mockery::mock(IDiffGenerator::class);
		$generator->shouldReceive('getExtension')->andReturn('php');
		$generator->shouldReceive('generateContent')->andReturn('<?php return 1;');

		$group = $this->createGroup('structures');
		$group->generator = $generator;
		$command = $this->createCommand([$group]);
		$commandTester = new CommandTester($command);

		// the diff is the default content source
		$commandTester->execute(['type' => 's', 'label' => 'diff']);
		Assert::match('%a%-diff.php', $this->getCreatedPath($commandTester));
		Assert::same('<?php return 1;', file_get_contents($this->getCreatedPath($commandTester)));

		$commandTester->execute(['type' => 's', 'label' => 'empty', '--empty' => true]);
		Assert::same('', file_get_contents($this->getCreatedPath($commandTester)));

		$command->setDefaultContentSource(CreateCommand::CONTENT_SOURCE_EMPTY);
		$commandTester->execute(['type' => 's', 'label' => 'default-empty']);
		Assert::same('', file_get_contents($this->getCreatedPath($commandTester)));

		$commandTester->execute(['type' => 's', 'label' => 'explicit-diff', '--diff' => true]);
		Assert::same('<?php return 1;', file_get_contents($this->getCreatedPath($commandTester)));
	}


	protected function tearDown(): void
	{
		parent::tearDown();
		Mockery::close();
	}


	private function createDefaultCommand(): CreateCommand
	{
		$driver = Mockery::mock(Nextras\Migrations\IDriver::class);
		return new CreateCommand($driver, new DefaultConfiguration(TEMP_DIR . '/migrations', $driver));
	}


	/**
	 * @param  list<Group> $groups
	 */
	private function createCommand(array $groups): CreateCommand
	{
		return new CreateCommand(Mockery::mock(Nextras\Migrations\IDriver::class), new Configuration($groups, []));
	}


	private function createGroup(string $name): Group
	{
		$group = new Group();
		$group->name = $name;
		$group->enabled = true;
		$group->directory = TEMP_DIR . '/' . $name;
		$group->dependencies = [];
		return $group;
	}


	private function getCreatedPath(CommandTester $commandTester): string
	{
		return rtrim($commandTester->getDisplay(), "\n");
	}
}

$test = new CreateCommandTest();
$test->run();
