<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Loaded after Arm's own-source bootstrap, inside its fresh observation child.
$population = getenv('STDNUM_COMMON_CLASSES');
if ($population === false || $population === '') {
    throw new RuntimeException('Set STDNUM_COMMON_CLASSES to the independently pinned population JSON.');
}
$classes = json_decode((string) file_get_contents($population), true, flags: JSON_THROW_ON_ERROR);
require_once __DIR__.'/Projection.php';
\Stdnum\Tests\Differential\CommonSet\Projection::select($classes, $armRoot);
putenv('STDNUM_PROJECT_OBSERVATIONS=1');
require __DIR__.'/../Probe.php';
