# Integration with Symfony

Nextras Migrations ships with a Symfony **Bundle** and Symfony **Console commands**.


## Installation

Enable `NextrasMigrationsBundle` in `config/bundles.php`

```php
return [
	...
	Nextras\Migrations\Bridges\SymfonyBundle\NextrasMigrationsBundle::class => ['all' => true],
];
```


## Configuration

Create file `config/packages/nextras_migrations.yaml` with the following content:

```yaml
nextras_migrations:
    dir: '%kernel.project_dir%/migrations' # migrations base directory
    driver: pgsql                          # pgsql, mysql or sqlite
    dbal: nextras                          # nextras, nette, doctrine or dibi
    with_dummy_data: '%kernel.debug%'
    transactions: perRun                   # perRun, perMigration or none, see Transactions in docs/default.md
```

With the `pgsql` driver, the `extra_schemas` option lists other schemas which reset empties, see [PostgreSQL notes](default.md#postgresql).



## Usage

See [Symfony Commands](symfony-console.md).
