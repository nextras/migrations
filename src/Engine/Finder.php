<?php declare(strict_types = 1);

/**
 * This file is part of the Nextras community extensions of Nette Framework
 *
 * @license    New BSD License
 * @link       https://github.com/nextras/migrations
 */

namespace Nextras\Migrations\Engine;

use Nextras\Migrations\Entities\File;
use Nextras\Migrations\Entities\Group;
use Nextras\Migrations\Exception;
use Nextras\Migrations\IOException;
use Nextras\Migrations\LogicException;


class Finder
{
	/**
	 * Finds files.
	 *
	 * @param  list<Group>  $groups
	 * @param  list<string> $extensions
	 * @return list<File>
	 * @throws Exception
	 */
	public function find(array $groups, array $extensions): array
	{
		$files = [];
		foreach ($groups as $group) {
			if (!$group->enabled) {
				continue;
			}

			foreach ($this->getFilesRecursive($group->directory) as $path) {
				$file = new File;
				$file->group = $group;
				$file->name = $this->getName($path);
				$file->path = $group->directory . '/' . $path;
				$file->extension = $this->getExtension($file, $extensions);
				$content = $this->getContent($file);
				$file->checksum = md5($content);
				$file->transactional = $this->isTransactional($file, $content);

				$files[] = $file;
			}
		}
		return $files;
	}


	/**
	 * Returns logical name of migration file.
	 *
	 * @param  string $path relative path to group directory
	 */
	protected function getName(string $path): string
	{
		$parts = explode('/', $path);
		$dirName = implode('-', array_slice($parts, 0, -1));
		$fileName = implode('-', array_slice($parts, -1));
		$isPrefix = str_starts_with($fileName, $dirName);
		return ($isPrefix ? $fileName : "$dirName-$fileName");
	}


	/**
	 * Returns file extension.
	 *
	 * @param  list<string> $extensions
	 * @throws Exception
	 */
	protected function getExtension(File $file, array $extensions): string
	{
		$fileExt = null;

		foreach ($extensions as $extension) {
			if (str_ends_with($file->name, $extension)) {
				if ($fileExt !== null) {
					throw new LogicException(sprintf(
						'Finder: Extension of "%s" is ambiguous, both "%s" and "%s" can be used.',
						$file->group->directory . '/' . $file->name, $fileExt, $extension
					));

				} else {
					$fileExt = $extension;
				}
			}
		}

		if ($fileExt === null) {
			throw new LogicException(sprintf(
				'Finder: No extension matched "%s". Supported extensions are %s.',
				$file->group->directory . '/' . $file->name, '"' . implode('", "', $extensions) . '"'
			));
		}

		return $fileExt;
	}


	protected function getContent(File $file): string
	{
		$content = @file_get_contents($file->path);
		if ($content === false) {
			throw new IOException("Unable to read '$file->path'.");
		}

		return str_replace(["\r\n", "\r"], "\n", $content);
	}


	/**
	 * Returns false if the file contains the "nextras-migrations: no-transaction" directive,
	 * written as a whole-line comment starting with "--", "#" or "//".
	 *
	 * @throws LogicException
	 */
	protected function isTransactional(File $file, string $content): bool
	{
		$transactional = true;
		preg_match_all('~^[ \t]*(?:--|#|//)[ \t]*nextras-migrations:[ \t]*(.*?)[ \t]*$~m', $content, $matches);

		foreach ($matches[1] as $directive) {
			if ($directive !== 'no-transaction') {
				throw new LogicException(sprintf(
					'Finder: Unknown directive "nextras-migrations: %s" in "%s". The only supported directive is "nextras-migrations: no-transaction".',
					$directive, $file->path
				));
			}

			$transactional = false;
		}

		return $transactional;
	}


	/**
	 * @return list<string>
	 * @throws IOException
	 */
	protected function getFilesRecursive(string $dir): array
	{
		$items = $this->getItems($dir);
		foreach ($items as $i => $item) {
			// skip '.', '..' and hidden files
			if (str_starts_with($item, '.')) {
				unset($items[$i]);

			// year or month
			} elseif (ctype_digit($item) /*&& is_dir($item)*/) {
				unset($items[$i]);
				foreach ($this->getFilesRecursive("$dir/$item") as $subItem) {
					$items[] = "$item/$subItem";
				}
			}
		}

		return array_values($items);
	}


	/**
	 * @return list<string>
	 */
	protected function getItems(string $dir): array
	{
		return @scandir($dir) ?: []; // directory may not exist
	}
}
