# Integration with Nette

Nextras Migrations ships with a Nette **DI extension** and Symfony **Console commands**. Usage of Symfony Console is optional but recommended and can be integrated with Nette through [Contributte Console](https://github.com/contributte/console).


## Basic Configuration

```neon
extensions:
	console: Contributte\Console\DI\ConsoleExtension(%consoleMode%)
	migrations: Nextras\Migrations\Bridges\NetteDI\MigrationsExtension

migrations:
	dir: %appDir%/../migrations # migrations base directory
	driver: pgsql               # pgsql, mysql or sqlite
	dbal: nextras               # nextras, nette, doctrine or dibi
	withDummyData: %debugMode%
	transactions: perRun        # perRun, perMigration or none, see Transactions in docs/default.md
```

With the `pgsql` driver, the `extraSchemas` option lists other schemas which reset empties, see [PostgreSQL notes](default.md#postgresql).


## Configuration of Custom Groups

By default, Nextras Migrations defines 3 groups located in a directory specified by the `dir` option:

* `structures` (always enabled),
* `basic-data` (always enabled) and
* `dummy-data` (enabled when the `withDummyData` option is `true`).


You can optionally overwrite these default groups with the `groups` option.

```neon
migrations:
	# ...
	groups:
		customGroup:
			enabled: true
			directory: %appDir%/../migrations/customGroup
			dependencies: [anotherCustomGroup]
			generator: null
		anotherCustomGroup:
			# ...
```


## Usage

See [Symfony Commands](symfony-console.md).
