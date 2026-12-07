# Integration with Plain PHP

Create a new PHP file (e.g. `./migrations/run.php`) with the following content:

```php
use Nextras\Migrations\Bridges;
use Nextras\Migrations\Drivers;
use Nextras\Migrations\Engine;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\Extensions;
use Nextras\Migrations\Printers;

require __DIR__ . '/../vendor/autoload.php';


$conn = new Nextras\Dbal\Connection(...);
// or   new Nette\Database\Connection(...);
// or   new Doctrine\Dbal\Connection(...);
// or   new DibiConnection(...);


$dbal = new Bridges\NextrasDbal\NextrasAdapter($conn);
// or   new Bridges\NetteDatabase\NetteAdapter($conn);
// or   new Bridges\DoctrineDbal\DoctrineAdapter($conn);
// or   new Bridges\Dibi\DibiAdapter($conn);

$driver = new Drivers\PgSqlDriver($dbal);
// or     new Drivers\MySqlDriver($dbal);
// or     new Drivers\SqliteDriver($dbal);

$runner = new Engine\Runner($driver, new Printers\Console());
// or     new Engine\Runner($driver, new Printers\Console(), Engine\Runner::TRANSACTIONS_PER_MIGRATION);
// (TRANSACTIONS_PER_RUN, TRANSACTIONS_PER_MIGRATION or TRANSACTIONS_NONE, see Transactions in default.md)

$baseDir = __DIR__;
$groups = [
	'structures' => [],
	'basic-data' => ['structures'],
	'dummy-data' => ['basic-data'],
];

foreach ($groups as $name => $dependencies) {
	$group = new Group();
	$group->name = $name;
	$group->directory = "$baseDir/$name";
	$group->dependencies = $dependencies;
	$group->enabled = true; // e.g. disable dummy-data on production
	$runner->addGroup($group);
}

$runner->addExtensionHandler('sql', new Extensions\SqlHandler($driver));

$runner->run(Engine\Runner::MODE_CONTINUE);
// or        Engine\Runner::MODE_RESET to drop all tables and views and start from scratch
// or        Engine\Runner::MODE_INIT to print the initialization SQL for all present migrations
// or        Engine\Runner::MODE_STATUS to list new migrations without executing them
```


Run the script in a terminal.
