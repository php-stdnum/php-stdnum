<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Optional CLI prepend for Pest Mutate 3.0.5. The parent collects coverage.
// Serial children need their own PHPUnit event output and result cache.
$render = getenv('PEST_MUTATION_FILE');
if ($render === false) {
    return;
}

$output = getenv('STDNUM_PEST_OUTPUT');
if ($output === false || ! is_dir($output)) {
    throw new RuntimeException('Set STDNUM_PEST_OUTPUT to the run directory.');
}

// Two source positions can render identical bytes in the same Pest run.
$worker = getenv('UNIQUE_TEST_TOKEN') ?: getmypid();
$log = $output.'/'.basename($render).'.'.$worker;
ini_set('error_log', $log.'.php-errors');
ini_set('log_errors', '1');
$_SERVER['argv'] = array_values(array_filter(
    $_SERVER['argv'],
    static fn (string $argument): bool => ! str_starts_with($argument, '--coverage-php=')
        && ! str_starts_with($argument, '--cache-directory='),
));
$_SERVER['argv'][] = '--cache-directory='.$output.'/cache-'.getenv('TEST_TOKEN');
$_SERVER['argv'][] = '--log-events-text='.$log.'.events';
