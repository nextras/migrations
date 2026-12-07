# Nextras Migrations

- **Supported databases:** PostgreSQL (see [PostgreSQL notes](#postgresql)), MySQL, SQLite (see [SQLite notes](#sqlite))
- **Supported DBALs:** [Nextras DBAL](https://github.com/nextras/dbal), [Nette Database](https://github.com/nette/database), [Doctrine DBAL](https://github.com/doctrine/dbal) and [dibi](https://github.com/dg/dibi)
- **Integrations:** [Nette Extension](nette-extension.md), [Symfony Bundle](symfony-bundle.md), [Symfony Console](symfony-console.md) and [plain PHP](plain-php.md)

---


## Organizing Migrations

Migrations are located in one or more directories (called **groups**). Unless configured otherwise, Nextras Migrations defines three groups.

1. `structures`
	- used for queries altering database structure (`CREATE TABLE ...`, `ALTER TABLE ...`) and for data migrations queries required to support the structural changes
2. `basic-data`
	- used for queries which insert, update or delete basic data required to start the application
	- used for both development and production
3. `dummy-data`
	- used for queries which insert, update or delete dummy data used when developing the application
	- used only for development

Migrations are executed in alphabetical order (by filename), e.g. `structures/2015-03-17-aaa.sql` is executed before `dummy-data/2015-03-17-zzz.sql`.
The following structure is recommended and used by Symfony Console Commands by default:

```
migrations
├── basic-data                           # for both development and production
│   ├── 2015-03-16-170342-languages.sql  # YYYY-MM-DD-HHMMSS-label.extension
│   └── ...
├── dummy-data                           # for development on localhost
│   ├── 2015-03-17-104235-users.sql
│   └── ...
└── structures                           # create, alter tables...
    ├── 2015-03-17-155419-users.sql
    └── ...
```

Optionally, you can use a **deep directory structure** which is suitable if you have a lot of migrations:

```
migrations/
├── basic-data/
│   └── 2015/
│       ├── 03/
│       │   ├── 2015-03-16-170342-languages.sql
│       │   └── ...
│       └── 04/
│           └── ...
└── ...
```

---


## Writing Migrations

Migrations can be written as a file with any extension that has a defined extension handler. The two built-in extension handlers are SQL and PHP. Migrations can be written manually or generated through a diff generator. The only built-in diff generator is a `structures` generator for Doctrine.

The Doctrine generator never drops tables or sequences that are not mapped to entities, such as the migrations table itself. It can still drop columns, indexes and foreign keys of mapped tables, so review the generated SQL before running it. With Doctrine ORM 3 this includes foreign keys from mapped tables to unmapped ones, which ORM 2 keeps. To leave such queries out of generated migrations, list them in a file passed as the `ignoredQueriesFile` option (`ignored_queries_file` in Symfony).

## Transactions

The `transactions` option sets how migrations are wrapped in transactions:

- `perRun` executes all migrations of a run in a single transaction. If a migration fails, the whole run is rolled back and the database stays as it was before the run. This is the default for PostgreSQL and SQLite. MySQL does not support it.
- `perMigration` executes each migration in its own transaction. If a migration fails, only that migration is rolled back and the migrations executed before it stay applied. This is the default for MySQL. Before 4.0 all databases worked this way: set `transactions: perMigration` to keep that behaviour on PostgreSQL.
- `none` executes migrations without transactions.

Each migration is recorded in the migrations table before it starts and marked as completed when it finishes. If a failed migration could not be rolled back, the error says so, and the next run stops until you fix the database manually or reset the migrations.

- MySQL commits DDL statements (`CREATE TABLE`, `ALTER TABLE`, ...) implicitly, so it rolls back only migrations without them.
- With `perRun`, the locks that migrations take (for example by `ALTER TABLE`) are held until the end of the run, so a long run may block the application for longer than with `perMigration`.
- On PostgreSQL, a value added by `ALTER TYPE ... ADD VALUE` cannot be used in the same transaction. With `perRun`, run the migration that adds it outside of a transaction (see below).

### Migrations Outside of a Transaction

Some statements cannot run in a transaction, such as `CREATE INDEX CONCURRENTLY` and `VACUUM` in PostgreSQL, or `VACUUM` in SQLite. SQLite also ignores `PRAGMA foreign_keys` in a transaction. To run a migration outside of a transaction, add this line to it:

```sql
-- nextras-migrations: no-transaction
CREATE INDEX CONCURRENTLY "users_email" ON "users" ("email");
```

The line is a whole-line comment starting with `--`, `#` or `//`, so PHP migrations can use it too, for example when they commit their own transactions. With `perRun`, the migrations executed before it are committed first, and the migrations after it run in a new transaction. If the migration fails, the queries executed before the failure stay applied.

## PostgreSQL

The migrations table is in the `public` schema, or in the schema passed as the third argument of `PgSqlDriver`. Reset drops this schema and creates it again. If your migrations use other schemas as well, list them in the extra schemas option and reset drops and creates them too:

```neon
# Nette
migrations:
	driver: pgsql
	extraSchemas: [accounting, audit]
```

```yaml
# Symfony
nextras_migrations:
    driver: pgsql
    extra_schemas: [accounting, audit]
```

```php
// plain PHP
$driver = new Drivers\PgSqlDriver($dbal, extraSchemas: ['accounting', 'audit']);
```

The Nette option works only with `driver: pgsql`. If you configure the driver yourself, for example to change its schema, pass the schemas to its constructor:

```neon
migrations:
	driver: Nextras\Migrations\Drivers\PgSqlDriver(schema: app, extraSchemas: [accounting, audit])
```

Reset creates these schemas even if they did not exist before, so migrations must not create them with a plain `CREATE SCHEMA` (use `CREATE SCHEMA IF NOT EXISTS`).

## SQLite

SQLite is supported with Nette Database, Doctrine DBAL, dibi and Nextras DBAL 6.0+ (older Nextras DBAL versions have no SQLite driver).

- SQLite has no advisory locks, so the driver locks the database by `flock()` on a `<database file>.lock` file next to the database. The lock is released by the operating system even if the process crashes. In-memory and temporary databases are not locked. The `.lock` file stays in place after the migrations finish (deleting it would let two processes lock two different files), so you may want to add it to `.gitignore`.
- `PRAGMA foreign_keys = OFF` is set on the connection, the same way as `foreign_key_checks = 0` on MySQL, so that migrations can add columns with foreign keys and default values (`ALTER TABLE ... ADD ... REFERENCES ...`). Foreign key actions such as `ON DELETE CASCADE` do not run in migrations either. Foreign keys stay off for the rest of the connection: if your application keeps using the connection after running migrations (for example in tests, or when it migrates on startup), run `PRAGMA foreign_keys = ON` yourself.
- The `executed` column is always stored as `Y-m-d H:i:s` text, regardless of the DBAL.
- The Doctrine `structures` diff generator is not tested on SQLite. Doctrine reports an integer `#[ORM\Id]` without `#[ORM\GeneratedValue]` as changed even when the schema is in sync, because SQLite makes an `INTEGER PRIMARY KEY` column the row id and Doctrine reads it back as auto-increment. Each generated migration then rebuilds such a table through a `__temp__` copy.
