<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

require getenv('STDNUM_APP_AUTOLOAD') ?: __DIR__.'/vendor/autoload.php';

$package = getenv('STDNUM_SOURCE_ROOT') ?: dirname(__DIR__, 3);
require_once $package.'/tests/Integration/Fixtures/IdentifierSamples.php';
require_once $package.'/tests/Contract/TraceSurvey.php';
require_once __DIR__.'/Application.php';
