<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Pest can exit successfully for a risky, skipped or incomplete test, whatever phpunit.xml asks for.
if ($argc !== 4) {
    throw new RuntimeException('Expected a JUnit report, a runner log and a test list or --host.');
}
[$program, $report, $output, $list] = $argv;
$xml = simplexml_load_file($report, options: LIBXML_NONET);
if ($xml === false || $xml->getName() !== 'testsuites' || count($xml->testsuite) !== 1 || count($xml->children()) !== 1) {
    throw new RuntimeException('Expected one complete JUnit report.');
}

$names = [];
foreach ($xml->xpath('//testcase') as $case) {
    $count = (string) $case['assertions'];
    $name = $case['class'].'::'.$case['name'];
    if (trim((string) $case['class']) === '' || trim((string) $case['name']) === ''
        || ! ctype_digit($count) || (int) $count === 0 || count($case->children()) > 0) {
        throw new RuntimeException('Invalid, failed, skipped, incomplete or risky test: '.$name);
    }
    // PHPUnit leaves the data set out of the name when a test description contains a dollar sign.
    if (isset($names[$name])) {
        throw new RuntimeException('Two tests share a name, so a failure would not tell them apart: '.$name);
    }
    $names[$name] = (string) $case['file'];
}

foreach ($xml->xpath('//testsuite') as $suite) {
    $cases = $suite->xpath('.//testcase');
    $assertions = 0;
    foreach ($cases as $case) {
        $assertions += (int) $case['assertions'];
    }
    if (! $cases || ! isset($suite['errors'], $suite['failures'], $suite['skipped'])
        || (string) $suite['tests'] !== (string) count($cases)
        || (string) $suite['assertions'] !== (string) $assertions
        || count($suite->children()) !== count($suite->testsuite) + count($suite->testcase)) {
        throw new RuntimeException('Missing or inconsistent suite totals.');
    }
    foreach (['errors', 'failures', 'skipped', 'warnings', 'risky', 'incomplete'] as $problem) {
        if (isset($suite[$problem]) && (string) $suite[$problem] !== '0') {
            throw new RuntimeException('Unexpected JUnit count for '.$problem);
        }
    }
}

// Framework hosts use their own configuration and check the installed sources separately.
if ($list !== '--host') {
    $expected = json_decode(file_get_contents($list), true, flags: JSON_THROW_ON_ERROR);
    $root = dirname(__DIR__);
    if ($expected['root'] !== $root || ! is_file($root.'/composer.lock') || $expected['lock'] !== hash_file('sha256', $root.'/composer.lock')) {
        throw new RuntimeException('Different source directory or dependency lock.');
    }
    ksort($expected['cases']);
    ksort($names);
    if ($names !== $expected['cases']) {
        throw new RuntimeException('The JUnit cases or files differ from the discovered suite.');
    }
}

$summary = '/^\s*(?|Tests:\s+(\d+) passed \((\d+) assertions?\)|OK \((\d+) tests?, (\d+) assertions?\))\s*$/m';
// ParaTest prints the path of its configuration, which can contain any word.
$log = preg_replace(['/\x1b\[[0-9;]*[a-zA-Z]/', '/^Configuration:.*$/m'], '', file_get_contents($output));
if (preg_match_all($summary, $log, $matches, PREG_SET_ORDER) !== 1
    || (int) $matches[0][1] !== count($names)
    || (int) $matches[0][2] !== (int) $xml->testsuite[0]['assertions']
    || preg_match('/\b(warnings?|deprecated|deprecations?|incomplete|skipped|risky|notices?|errors?|failures?|failed)\b/i', $log)) {
    throw new RuntimeException('The printed summary and JUnit report must agree and contain no diagnostics.');
}
