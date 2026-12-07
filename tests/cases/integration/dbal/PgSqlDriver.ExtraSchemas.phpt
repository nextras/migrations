<?php declare(strict_types = 1);

/**
 * @testCase
 * @dataProvider ../../../dbals.ini
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Drivers\PgSqlDriver;
use Nextras\Migrations\Engine\Runner;
use Nextras\Migrations\IDbal;
use Nextras\Migrations\IDriver;
use Tester\Assert;
use Tester\Environment;

require __DIR__ . '/../../../bootstrap.php';


class PgSqlDriverExtraSchemasTest extends IntegrationTestCase
{
	protected function setUp(): void
	{
		if (Environment::loadData()['driver'] !== 'pgsql') {
			Environment::skip('PostgreSQL only.');
		}

		parent::setUp();
	}


	protected function tearDown(): void
	{
		$this->dbal->exec('DROP SCHEMA IF EXISTS ' . $this->dbal->escapeIdentifier($this->getExtraSchema()) . ' CASCADE');
		parent::tearDown();
	}


	public function testResetEmptiesExtraSchemas(): void
	{
		$schema = $this->dbal->escapeIdentifier($this->dbName);
		$extraSchema = $this->dbal->escapeIdentifier($this->getExtraSchema());
		$this->dbal->exec("CREATE SCHEMA $extraSchema");
		$this->dbal->exec("CREATE TABLE $extraSchema.\"roles\" (\"id\" int PRIMARY KEY)");
		$this->dbal->exec("CREATE TABLE $schema.\"users\" (\"role_id\" int REFERENCES $extraSchema.\"roles\" (\"id\"))");

		$this->runner->run(Runner::MODE_RESET);
		Assert::same([
			'Nextras Migrations',
			'RESET',
			'No migration needs to be executed.',
			'OK',
		], $this->printer->lines);

		Assert::same(['m'], $this->getTables($this->dbName));
		Assert::same([], $this->getTables($this->getExtraSchema()));
	}


	public function testResetCreatesMissingExtraSchemas(): void
	{
		$this->runner->run(Runner::MODE_RESET);
		Assert::same('OK', end($this->printer->lines));

		$rows = $this->dbal->query('SELECT 1 FROM "information_schema"."schemata" WHERE "schema_name" = ' . $this->dbal->escapeString($this->getExtraSchema()));
		Assert::count(1, $rows);
	}


	protected function getGroups(string $dir): array
	{
		return [];
	}


	protected function createDriver(string $name, IDbal $dbal): IDriver
	{
		return new PgSqlDriver($dbal, 'm', $this->dbName, [$this->getExtraSchema()]);
	}


	private function getExtraSchema(): string
	{
		return $this->dbName . '_extra';
	}


	/**
	 * @return list<string>
	 */
	private function getTables(string $schema): array
	{
		$rows = $this->dbal->query('SELECT "table_name" FROM "information_schema"."tables" WHERE "table_schema" = ' . $this->dbal->escapeString($schema) . ' ORDER BY "table_name"');
		return array_column($rows, 'table_name');
	}
}


(new PgSqlDriverExtraSchemasTest)->run();
