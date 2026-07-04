<?php declare(strict_types=1);

/**
 * This file is part of the Nette Framework (https://nette.org)
 * Copyright (c) 2004 David Grudl (https://davidgrudl.com)
 */

namespace Nette\Bootstrap\Extensions;

use Nette;
use Nette\DI\Attributes\Hook;
use Nette\DI\{ContainerBuilder, Phase};
use Nette\Schema\Expect;
use function function_exists;


/**
 * Sets PHP ini directives from configuration.
 */
final class PhpIniExtension extends Nette\DI\CompilerExtension
{
	public function getConfigSchema(): Nette\Schema\Schema
	{
		return Expect::arrayOf(
			Expect::type('scalar|null')->dynamic(),
			Expect::string(),
		);
	}


	#[Hook(Phase::Register)]
	public function doConfigurePhpIni(ContainerBuilder $builder): void
	{
		foreach ((array) $this->config as $name => $value) {
			if (!function_exists('ini_set')) {
				throw new Nette\NotSupportedException('Required function ini_set() is disabled.');
			}

			if ($value !== null) {
				$this->initialization->addBody('ini_set(?, (string) (?));', [$name, $value]);
			}
		}
	}
}
