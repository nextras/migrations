<?php declare(strict_types = 1);

namespace NextrasTests\Migrations;

use Nextras\Migrations\Entities\Migration;
use Nextras\Migrations\IDriver;


/**
 * In-memory driver which records calls, a rollback discards migrations inserted in the transaction.
 */
class TestDriver implements IDriver
{
	/** @var list<string> called methods */
	public array $log = [];

	/** @var list<Migration> */
	public array $migrations = [];

	/** @var array<string, \Throwable> (method => exception thrown by the method) */
	public array $failures = [];

	/** @var bool true makes perRun the default transactions of Runner, false perMigration */
	public bool $transactionalDdl = false;

	private ?int $transactionStart = null;


	public function setupConnection(): void
	{
		$this->record('setupConnection');
	}


	public function emptyDatabase(): void
	{
		$this->record('emptyDatabase');
		$this->migrations = [];
	}


	public function loadFile(string $path): int
	{
		$this->record('loadFile ' . basename($path));
		return 1;
	}


	public function supportsTransactionalDdl(): bool
	{
		return $this->transactionalDdl;
	}


	/**
	 * Commits the open transaction without recording a call, as MySQL does before a DDL statement.
	 */
	public function commitImplicitly(): void
	{
		$this->transactionStart = null;
	}


	public function beginTransaction(): void
	{
		$this->record('beginTransaction');
		$this->transactionStart = count($this->migrations);
	}


	public function commitTransaction(): void
	{
		$this->record('commitTransaction');
		$this->transactionStart = null;
	}


	public function rollbackTransaction(): void
	{
		$this->record('rollbackTransaction');
		$this->migrations = array_slice($this->migrations, 0, $this->transactionStart);
		$this->transactionStart = null;
	}


	public function lock(): void
	{
		$this->record('lock');
	}


	public function unlock(): void
	{
		$this->record('unlock');
	}


	public function createTable(): void
	{
		$this->record('createTable');
	}


	public function dropTable(): void
	{
		$this->record('dropTable');
	}


	public function insertMigration(Migration $migration): void
	{
		$this->record("insertMigration $migration->group/$migration->filename");
		$migration->id = count($this->migrations) + 1;
		$migration->completed = false;
		$this->migrations[] = $migration;
	}


	public function markMigrationAsReady(Migration $migration): void
	{
		$this->record("markMigrationAsReady $migration->group/$migration->filename");
		$migration->completed = true;
	}


	public function getAllMigrations(): array
	{
		$this->record('getAllMigrations');
		return array_map(fn(Migration $migration): Migration => clone $migration, $this->migrations);
	}


	public function getInitTableSource(): string
	{
		return 'CREATE TABLE migrations;';
	}


	public function getInitMigrationsSource(array $files): string
	{
		$out = '';
		foreach ($files as $file) {
			$out .= "INSERT INTO migrations VALUES ('{$file->group->name}', '$file->name', '$file->checksum');\n";
		}
		return $out;
	}


	public function addMigration(string $group, string $filename, string $checksum, bool $completed = true): void
	{
		$migration = new Migration();
		$migration->id = count($this->migrations) + 1;
		$migration->group = $group;
		$migration->filename = $filename;
		$migration->checksum = $checksum;
		$migration->executedAt = new \DateTime('2020-01-01 00:00:00');
		$migration->completed = $completed;
		$this->migrations[] = $migration;
	}


	private function record(string $call): void
	{
		$this->log[] = $call;
		$method = explode(' ', $call)[0];
		if (isset($this->failures[$method])) {
			throw $this->failures[$method];
		}
	}
}
