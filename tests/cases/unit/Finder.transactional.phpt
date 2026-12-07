<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Engine\Finder;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\LogicException;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class FinderTransactionalTest extends Tester\TestCase
{
	public function testDirective(): void
	{
		$files = $this->find([
			'none.sql' => "SELECT 1;\n",
			'sql.sql' => "-- nextras-migrations: no-transaction\nCREATE INDEX CONCURRENTLY ...;\n",
			'hash.sql' => "SELECT 1;\n  #nextras-migrations:no-transaction  \r\nSELECT 2;\n",
			'php.php' => "<?php declare(strict_types = 1);\n// nextras-migrations: no-transaction\n",
			'inline.sql' => "SELECT 1; -- nextras-migrations: no-transaction\n",
			'block.sql' => "/* nextras-migrations: no-transaction */\nSELECT 1;\n",
		]);

		Assert::same([
			'block.sql' => true,
			'hash.sql' => false,
			'inline.sql' => true,
			'none.sql' => true,
			'php.php' => false,
			'sql.sql' => false,
		], $files);
	}


	public function testUnknownDirective(): void
	{
		Assert::exception(
			fn() => $this->find(['typo.sql' => "-- nextras-migrations: no-transactions\nSELECT 1;\n"]),
			LogicException::class,
			'Finder: Unknown directive "nextras-migrations: no-transactions" in "%a%/typo.sql". The only supported directive is "nextras-migrations: no-transaction".',
		);
	}


	/**
	 * @param  array<string, string> $files (name => content)
	 * @return array<string, bool> (name => transactional)
	 */
	private function find(array $files): array
	{
		$dir = TEMP_DIR . '/structures';
		@mkdir($dir); // @ - directory may already exist
		foreach ($files as $name => $content) {
			file_put_contents("$dir/$name", $content);
		}

		$group = new Group();
		$group->name = 'structures';
		$group->directory = $dir;
		$group->dependencies = [];
		$group->enabled = true;

		$result = [];
		foreach ((new Finder())->find([$group], ['sql', 'php']) as $file) {
			$result[$file->name] = $file->transactional;
		}
		ksort($result);
		return $result;
	}
}


(new FinderTransactionalTest)->run();
