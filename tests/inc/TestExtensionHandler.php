<?php declare(strict_types = 1);

namespace NextrasTests\Migrations;

use Nextras\Migrations\Entities\File;
use Nextras\Migrations\IExtensionHandler;


class TestExtensionHandler implements IExtensionHandler
{
	/** @var list<string> executed files as "group/name" */
	public array $executed = [];

	/** @var array<string, \Throwable> (file name => exception thrown when executing the file) */
	public array $failures = [];


	public function execute(File $file): int
	{
		$this->executed[] = "{$file->group->name}/{$file->name}";

		if (isset($this->failures[$file->name])) {
			throw $this->failures[$file->name];
		}

		return 2;
	}
}
