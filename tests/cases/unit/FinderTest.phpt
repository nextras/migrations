<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Engine\Finder;
use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\IOException;
use Nextras\Migrations\LogicException;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class FinderTest extends Tester\TestCase
{
	private Finder $finder;


	protected function setUp(): void
	{
		parent::setUp();
		$this->finder = new Finder();
	}


	public function testFind(): void
	{
		$this->createFiles([
			'structures/001.sql' => 'CREATE TABLE a;',
			'structures/002.php' => '<?php return 1;',
			'structures/.hidden.sql' => 'SELECT 1;',
			'structures/2015/2015-03-04.sql' => 'SELECT 2;',
			'structures/2015/03/04-label.sql' => 'SELECT 3;',
			'data/003.sql' => 'INSERT INTO a;',
		]);

		$structures = $this->createGroup('structures');
		$data = $this->createGroup('data');

		$files = $this->finder->find([$structures, $data], ['sql', 'php']);
		usort($files, fn(File $a, File $b): int => strcmp($a->path, $b->path));

		Assert::same([
			[$data, '003.sql', TEMP_DIR . '/data/003.sql', 'sql', md5('INSERT INTO a;')],
			[$structures, '001.sql', TEMP_DIR . '/structures/001.sql', 'sql', md5('CREATE TABLE a;')],
			[$structures, '002.php', TEMP_DIR . '/structures/002.php', 'php', md5('<?php return 1;')],
			[$structures, '2015-03-04-label.sql', TEMP_DIR . '/structures/2015/03/04-label.sql', 'sql', md5('SELECT 3;')],
			[$structures, '2015-03-04.sql', TEMP_DIR . '/structures/2015/2015-03-04.sql', 'sql', md5('SELECT 2;')],
		], array_map(fn(File $file): array => [$file->group, $file->name, $file->path, $file->extension, $file->checksum], $files));
	}


	public function testSkipsDisabledGroupsAndMissingDirectories(): void
	{
		$this->createFiles(['data/001.sql' => 'INSERT INTO a;']);

		$data = $this->createGroup('data');
		$data->enabled = false;
		$missing = $this->createGroup('missing');

		Assert::same([], $this->finder->find([$data, $missing], ['sql']));
	}


	public function testChecksumIgnoresLineEndings(): void
	{
		$this->createFiles([
			'structures/lf.sql' => "SELECT 1;\nSELECT 2;\n",
			'structures/crlf.sql' => "SELECT 1;\r\nSELECT 2;\r\n",
			'structures/cr.sql' => "SELECT 1;\rSELECT 2;\r",
		]);

		$files = $this->finder->find([$this->createGroup('structures')], ['sql']);
		Assert::count(3, $files);

		foreach ($files as $file) {
			Assert::same(md5("SELECT 1;\nSELECT 2;\n"), $file->checksum, $file->name);
		}
	}


	public function testAmbiguousExtension(): void
	{
		$this->createFiles(['structures/001.data.sql' => 'SELECT 1;']);

		Assert::exception(
			fn() => $this->finder->find([$this->createGroup('structures')], ['sql', 'data.sql']),
			LogicException::class,
			'Finder: Extension of "' . TEMP_DIR . '/structures/001.data.sql" is ambiguous, both "sql" and "data.sql" can be used.',
		);
	}


	public function testNoExtensionMatched(): void
	{
		$this->createFiles(['structures/readme.txt' => '']);

		Assert::exception(
			fn() => $this->finder->find([$this->createGroup('structures')], ['sql', 'php']),
			LogicException::class,
			'Finder: No extension matched "' . TEMP_DIR . '/structures/readme.txt". Supported extensions are "sql", "php".',
		);
	}


	public function testUnreadableFile(): void
	{
		mkdir(TEMP_DIR . '/structures');
		symlink(TEMP_DIR . '/missing.sql', TEMP_DIR . '/structures/001.sql');

		Assert::exception(
			fn() => $this->finder->find([$this->createGroup('structures')], ['sql']),
			IOException::class,
			"Unable to read '" . TEMP_DIR . "/structures/001.sql'.",
		);
	}


	/**
	 * @param  array<string, string> $files (path relative to TEMP_DIR => content)
	 */
	private function createFiles(array $files): void
	{
		foreach ($files as $path => $content) {
			@mkdir(dirname(TEMP_DIR . '/' . $path), recursive: true); // @ - directory may already exist
			file_put_contents(TEMP_DIR . '/' . $path, $content);
		}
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
}


(new FinderTest)->run();
