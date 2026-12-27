<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Pest can exit successfully for a risky, skipped or incomplete test, whatever phpunit.xml asks for.
// Require the JUnit report and the summary printed by Pest or ParaTest to agree that every test passed.
[$program, $report, $output] = $argv;
$xml = simplexml_load_file($report, options: LIBXML_NONET);
if ($xml === false || $xml->getName() !== 'testsuites' || count($xml->testsuite) !== 1) {
    throw new RuntimeException('Expected one complete JUnit report.');
}

$suite = $xml->testsuite[0];
$cases = $suite->xpath('.//testcase');
if (! $cases || count($cases) !== (int) $suite['tests']) {
    throw new RuntimeException('Missing or inconsistent test count.');
}

$assertions = 0;
$names = [];
foreach ($cases as $case) {
    $count = (string) $case['assertions'];
    $name = $case['class'].'::'.$case['name'];
    if (! ctype_digit($count) || (int) $count === 0 || count($case->children()) > 0) {
        throw new RuntimeException('Failed, skipped, incomplete or risky test: '.$name);
    }
    // PHPUnit leaves the data set out of the name when a test description contains a dollar sign.
    if (isset($names[$name])) {
        throw new RuntimeException('Two tests share a name, so a failure would not tell them apart: '.$name);
    }
    $names[$name] = true;
    $assertions += (int) $count;
}

foreach (['errors', 'failures', 'skipped', 'warnings', 'risky', 'incomplete'] as $problem) {
    if ((int) $suite[$problem] !== 0) {
        throw new RuntimeException('Unexpected JUnit count for '.$problem);
    }
}

$summary = '/^\s*(?|Tests:\s+(\d+) passed \((\d+) assertions?\)|OK \((\d+) tests?, (\d+) assertions?\))\s*$/m';
// ParaTest prints the path of its configuration, which can contain any word.
$log = preg_replace(['/\x1b\[[0-9;]*[a-zA-Z]/', '/^Configuration:.*$/m'], '', file_get_contents($output));
if ($assertions !== (int) $suite['assertions']
    || preg_match_all($summary, $log, $matches, PREG_SET_ORDER) !== 1
    || (int) $matches[0][1] !== count($cases)
    || (int) $matches[0][2] !== $assertions
    || preg_match('/\b(warnings?|deprecated|deprecations?|incomplete|skipped|risky|notices?)\b/i', $log)) {
    throw new RuntimeException('The printed summary and JUnit report must agree and contain no diagnostics.');
}
