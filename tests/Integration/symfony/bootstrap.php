<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Composer\Autoload\ClassLoader;

$environment = getenv('STDNUM_SYMFONY_ENV') ?: __DIR__;
/** @var ClassLoader $loader */
$loader = require $environment.'/vendor/autoload.php';
$loader->addPsr4('Stdnum\\Tests\\', dirname(__DIR__, 2).'/');
require_once __DIR__.'/AttributeFixtureGenerator.php';
require_once __DIR__.'/RegisteredSubmission.generated.php';
require_once __DIR__.'/Kernel.php';
require_once __DIR__.'/InstallationKernel.php';
require_once __DIR__.'/SerializerFixtureGenerator.php';
require_once __DIR__.'/RegisteredIdentifiers.generated.php';
