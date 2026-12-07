<?php declare(strict_types = 1);

/**
 * This file is part of the Nextras community extensions of Nette Framework
 *
 * @license    New BSD License
 * @link       https://github.com/nextras/migrations
 */

namespace Nextras\Migrations\Drivers;

use DateTime;
use Nextras\Migrations\Entities\Migration;
use Nextras\Migrations\IDbal;
use Nextras\Migrations\IDriver;
use Nextras\Migrations\LockException;
use Nextras\MultiQueryParser\IMultiQueryParser;
use Nextras\MultiQueryParser\PostgreSqlMultiQueryParser;


/**
 * @author Jan Skrasek
 * @author Petr Prochazka
 * @author Jan Tvrdik
 */
class PgSqlDriver extends BaseDriver implements IDriver
{
	protected ?string $schemaQuoted = null;


	/**
	 * @param string $schema schema of the migrations table, reset drops and recreates it
	 * @param list<string> $extraSchemas other schemas used by migrations, reset drops and recreates them too
	 */
	public function __construct(
		IDbal $dbal,
		string $tableName = 'migrations',
		protected string $schema = 'public',
		protected array $extraSchemas = [],
	)
	{
		parent::__construct($dbal, $tableName);
	}


	protected function createMultiQueryParser(): IMultiQueryParser
	{
		return new PostgreSqlMultiQueryParser();
	}


	public function setupConnection(): void
	{
		parent::setupConnection();
		$this->schemaQuoted = $this->dbal->escapeIdentifier($this->schema);
	}


	public function emptyDatabase(): void
	{
		$schemasQuoted = array_map(
			fn(string $schema): string => $this->dbal->escapeIdentifier($schema),
			array_unique(array_merge([$this->schema], $this->extraSchemas)),
		);

		$this->dbal->exec('DROP SCHEMA IF EXISTS ' . implode(', ', $schemasQuoted) . ' CASCADE');

		foreach ($schemasQuoted as $schemaQuoted) {
			$this->dbal->exec("CREATE SCHEMA {$schemaQuoted}");
		}
	}


	public function supportsTransactionalDdl(): bool
	{
		return true;
	}


	public function beginTransaction(): void
	{
		$this->dbal->exec('START TRANSACTION');
	}


	public function commitTransaction(): void
	{
		$this->dbal->exec('COMMIT');
	}


	public function rollbackTransaction(): void
	{
		$this->dbal->exec('ROLLBACK');
	}


	public function lock(): void
	{
		try {
			$this->dbal->exec('SELECT pg_advisory_lock(-2099128779216184107)');

		} catch (\Exception $e) {
			throw new LockException('Unable to acquire a lock.', 0, $e);
		}
	}


	public function unlock(): void
	{
		try {
			$this->dbal->exec('SELECT pg_advisory_unlock(-2099128779216184107)');

		} catch (\Exception $e) {
			throw new LockException('Unable to release a lock.', 0, $e);
		}
	}


	public function createTable(): void
	{
		$this->dbal->exec($this->getInitTableSource());
	}


	public function dropTable(): void
	{
		$this->dbal->exec("DROP TABLE {$this->schemaQuoted}.{$this->tableNameQuoted}");
	}


	public function insertMigration(Migration $migration): void
	{
		$rows = $this->dbal->query("
			INSERT INTO {$this->schemaQuoted}.{$this->tableNameQuoted}" . '
			("group", "file", "checksum", "executed", "ready") VALUES (' .
				$this->dbal->escapeString($migration->group) . "," .
				$this->dbal->escapeString($migration->filename) . "," .
				$this->dbal->escapeString($migration->checksum) . "," .
				$this->dbal->escapeDateTime($migration->executedAt) . "," .
				$this->dbal->escapeBool(false) .
			")
			RETURNING id
		");

		$migration->id = (int) $rows[0]['id'];
	}


	public function markMigrationAsReady(Migration $migration): void
	{
		$this->dbal->exec("
			UPDATE {$this->schemaQuoted}.{$this->tableNameQuoted}" . '
			SET "ready" = TRUE
			WHERE "id" = ' . $this->dbal->escapeInt($migration->id)
		);
	}


	public function getAllMigrations(): array
	{
		$migrations = [];
		$result = $this->dbal->query("SELECT * FROM {$this->schemaQuoted}.{$this->tableNameQuoted} ORDER BY \"executed\"");
		foreach ($result as $row) {
			if (is_string($row['executed'])) {
				$executedAt = new DateTime($row['executed']);

			} elseif ($row['executed'] instanceof \DateTimeImmutable) {
				$executedAt = new DateTime('@' . $row['executed']->getTimestamp());

			} else {
				$executedAt = $row['executed'];
			}

			$migration = new Migration;
			$migration->id = (int) $row['id'];
			$migration->group = $row['group'];
			$migration->filename = $row['file'];
			$migration->checksum = $row['checksum'];
			$migration->executedAt = $executedAt;
			$migration->completed = (bool) $row['ready'];

			$migrations[] = $migration;
		}

		return $migrations;
	}


	public function getInitTableSource(): string
	{
		return preg_replace('#^\t{3}#m', '', trim("
			CREATE TABLE IF NOT EXISTS {$this->schemaQuoted}.{$this->tableNameQuoted} (" . '
				"id" serial4 NOT NULL,
				"group" varchar(100) NOT NULL,
				"file" varchar(100) NOT NULL,
				"checksum" char(32) NOT NULL,
				"executed" timestamp NOT NULL,
				"ready" boolean NOT NULL DEFAULT FALSE,
				PRIMARY KEY ("id"),
				CONSTRAINT "type_file" UNIQUE ("group", "file")
			) WITH (OIDS=FALSE);
		'));
	}


	public function getInitMigrationsSource(array $files): string
	{
		$out = '';
		foreach ($files as $file) {
			$out .= "INSERT INTO {$this->schemaQuoted}.{$this->tableNameQuoted} ";
			$out .= '("group", "file", "checksum", "executed", "ready") VALUES (' .
					$this->dbal->escapeString($file->group->name) . ", " .
					$this->dbal->escapeString($file->name) . ", " .
					$this->dbal->escapeString($file->checksum) . ", " .
					$this->dbal->escapeDateTime(new DateTime('now')) . ", " .
					$this->dbal->escapeBool(true) .
				");\n";
		}
		return $out;
	}
}
