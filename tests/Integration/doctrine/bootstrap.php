<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$environment = getenv('STDNUM_DOCTRINE_ENV') ?: __DIR__;
$loader = require $environment.'/vendor/autoload.php';
$root = getenv('STDNUM_DOCTRINE_PACKAGE') ?: dirname(__DIR__, 3);
$loader->addPsr4('Stdnum\\', $root.'/src');
$loader->addPsr4('Stdnum\\Tests\\', dirname(__DIR__, 3).'/tests');
require_once $root.'/src/Support/functions.php';
require_once $root.'/src/RO/Cnp/Functions.php';
