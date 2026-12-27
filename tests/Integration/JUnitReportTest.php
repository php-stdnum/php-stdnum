<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

it('compares the runner summary and every JUnit case with the discovered suite', function (string $fault): void {
    $root = dirname(__DIR__, 2);
    $work = sys_get_temp_dir().'/junit-'.bin2hex(random_bytes(8));
    mkdir($work, 0700);
    $list = [
        'root' => $root,
        'lock' => hash_file('sha256', $root.'/composer.lock'),
        'cases' => ['Suite::first' => 'tests/Suite.php::first', 'Suite::second' => 'tests/Suite.php::second'],
    ];
    $first = '<testcase class="Suite" name="first" file="tests/Suite.php::first" assertions="1"/>';
    $second = '<testcase class="Suite" name="second" file="tests/Suite.php::second" assertions="1"/>';
    $cases = $first.match ($fault) {
        'focused' => '',
        'duplicate' => $first,
        'foreign class' => str_replace('class="Suite"', 'class="Other"', $second),
        'foreign case' => str_replace('second', 'third', $second),
        'foreign file' => str_replace('tests/Suite.php', 'other/Suite.php', $second),
        'skipped', 'incomplete', 'risky', 'failure', 'error' => str_replace('/>', '><'.$fault.'/></testcase>', $second),
        default => $second,
    };
    $count = $fault === 'focused' ? 1 : 2;
    $totals = 'tests="'.$count.'" assertions="'.$count.'" errors="0" failures="0" skipped="0"';
    $inner = match ($fault) {
        'nested error' => str_replace('errors="0"', 'errors="1"', $totals),
        'nested count' => str_replace('tests="2"', 'tests="1"', $totals),
        default => $totals,
    };
    $xml = '<testsuites><testsuite '.$totals.'><testsuite '.$inner.'>'.$cases.'</testsuite></testsuite></testsuites>';
    $log = "Tests: $count passed ($count assertions)\n";
    match ($fault) {
        'empty' => $xml = '',
        'uncounted suite' => $xml = str_replace('errors="0"', '', $xml),
        'truncated' => $xml = substr($xml, 0, -5),
        'another checkout' => $list['root'] = $work,
        'another lock' => $list['lock'] = 'changed',
        'wrong summary' => $log = "Tests: 2 passed (1 assertion)\n",
        'warning' => $log .= "Warning: example\n",
        default => null,
    };

    try {
        file_put_contents($work.'/suite.xml', $xml);
        file_put_contents($work.'/suite.log', $log);
        file_put_contents($work.'/list.json', json_encode($list, JSON_THROW_ON_ERROR));
        $command = [PHP_BINARY, $root.'/bin/check-junit.php', $work.'/suite.xml', $work.'/suite.log', $work.'/list.json'];
        exec(implode(' ', array_map(escapeshellarg(...), $command)).' 2>&1', $output, $status);
        expect($status === 0)->toBe($fault === 'none', implode("\n", $output));
    } finally {
        unlink($work.'/suite.xml');
        unlink($work.'/suite.log');
        unlink($work.'/list.json');
        rmdir($work);
    }
})->with([
    'none', 'focused', 'duplicate', 'foreign class', 'foreign case', 'foreign file', 'skipped',
    'incomplete', 'risky', 'failure', 'error', 'nested error', 'nested count', 'uncounted suite', 'empty', 'truncated',
    'another checkout', 'another lock', 'wrong summary', 'warning',
]);
