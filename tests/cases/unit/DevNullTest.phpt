<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Migrations;

use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Entities\Migration;
use Nextras\Migrations\LogicException;
use Nextras\Migrations\Printers\DevNull;
use Tester;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


class DevNullTest extends Tester\TestCase
{
	public function testPrintsNothing(): void
	{
		$printer = new DevNull();

		ob_start();
		$printer->printIntro('continue');
		$printer->printToExecute([new File()]);
		$printer->printStatus([new Migration()], [new File()]);
		$printer->printExecute(new File(), 3, 0.1);
		$printer->printDone();
		$printer->printError(new LogicException('Something went wrong.')); // errors are not rethrown
		$printer->printSource('CREATE TABLE a;');

		Assert::same('', ob_get_clean());
	}
}


(new DevNullTest)->run();
