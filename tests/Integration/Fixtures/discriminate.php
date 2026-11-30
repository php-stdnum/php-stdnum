<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/**
 * Prove the fixture population contract detects a missing fixture and a missing
 * registry entry. All mutations occur in disposable physical source copies.
 * Usage: php tests/Integration/Fixtures/discriminate.php [evidence-directory]
 */
$root = dirname(__DIR__, 3);
$out = $argv[1] ?? sys_get_temp_dir().'/stdnum-population-faults-'.bin2hex(random_bytes(6));
if (! is_dir($out) && ! mkdir($out, 0o700, true)) {
    throw new RuntimeException('Cannot create evidence directory.');
}
$out = realpath($out);
$tree = $out.'/disposable';
if (file_exists($tree)) {
    throw new RuntimeException('Use a fresh evidence directory.');
}

function copyPopulationTree(string $from, string $to): void
{
    if (! mkdir($to, 0o700, true) && ! is_dir($to)) {
        throw new RuntimeException('Cannot create disposable source directory.');
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        $destination = $to.'/'.substr($entry->getPathname(), strlen($from) + 1);
        if ($entry->isDir()) {
            if (! mkdir($destination, 0o700) && ! is_dir($destination)) {
                throw new RuntimeException('Cannot copy source directory.');
            }
        } else {
            copyPopulationFile($entry->getPathname(), $destination);
        }
    }
}

function copyPopulationFile(string $from, string $to): void
{
    if (! copy($from, $to) || ! chmod($to, fileperms($from) & 07777)) {
        throw new RuntimeException('Cannot copy source file and its mode: '.$from);
    }
}

copyPopulationTree($root.'/src', $tree.'/src');
copyPopulationTree($root.'/resources', $tree.'/resources');
mkdir($tree.'/tests/Integration/Fixtures', 0o700, true);
copyPopulationFile($root.'/tests/Pest.php', $tree.'/tests/Pest.php');
copyPopulationFile($root.'/tests/Integration/IdentifierSamplesTest.php', $tree.'/tests/Integration/IdentifierSamplesTest.php');
copyPopulationFile(__DIR__.'/IdentifierSamples.php', $tree.'/tests/Integration/Fixtures/IdentifierSamples.php');
copyPopulationFile(__DIR__.'/FixturePopulation.php', $tree.'/tests/Integration/Fixtures/FixturePopulation.php');
$bootstrap = '<?php require '.var_export($root.'/vendor/autoload.php', true).';'
    .' spl_autoload_register(static function (string $class): void {'
    .' $prefix = str_starts_with($class, "Stdnum\\\\Tests\\\\") ? "Stdnum\\\\Tests\\\\" : "Stdnum\\\\";'
    .' if (!str_starts_with($class, $prefix)) return;'
    .' $base = $prefix === "Stdnum\\\\Tests\\\\" ? __DIR__."/tests/" : __DIR__."/src/";'
    .' $file = $base.str_replace("\\\\", "/", substr($class, strlen($prefix))).".php";'
    .' if (is_file($file)) require $file; }, true, true);'
    .' foreach ([Stdnum\\Registry\\Registry::class => "/src/Registry/Registry.php",'
    .' Stdnum\\Registry\\ManifestGenerator::class => "/src/Registry/ManifestGenerator.php",'
    .' Stdnum\\CH\\Ahv::class => "/src/CH/Ahv.php",'
    .' Stdnum\\Tests\\Integration\\Fixtures\\IdentifierSamples::class => "/tests/Integration/Fixtures/IdentifierSamples.php",'
    .' Stdnum\\Tests\\Integration\\Fixtures\\FixturePopulation::class => "/tests/Integration/Fixtures/FixturePopulation.php"] as $class => $path) {'
    .' if (realpath((new ReflectionClass($class))->getFileName()) !== realpath(__DIR__.$path)) throw new RuntimeException("Wrong source tree: ".$class); }';
file_put_contents($tree.'/bootstrap.php', $bootstrap);
file_put_contents($tree.'/phpunit.xml', '<phpunit bootstrap="bootstrap.php" failOnWarning="true" failOnRisky="true"><testsuites><testsuite name="population"><file>tests/Integration/IdentifierSamplesTest.php</file></testsuite></testsuites></phpunit>');

/** @return array{exit:int,tests:int,assertions:int,failures:int,errors:int,diagnostic:?string} */
function runPopulationContract(string $root, string $tree, string $out, string $label, ?string $expectedFailure = null): array
{
    $junit = $out.'/'.$label.'.xml';
    if (file_exists($junit)) {
        throw new RuntimeException('Use a fresh JUnit output path: '.$junit);
    }
    $pipes = [];
    $process = proc_open([PHP_BINARY, $root.'/vendor/bin/pest', '-c', $tree.'/phpunit.xml', '--parallel', '--processes=28', '--filter=pins the complete integration fixture population', '--colors=never', '--log-junit='.$junit], [0 => ['pipe', 'r'], 1 => ['file', $out.'/'.$label.'.log', 'w'], 2 => ['file', $out.'/'.$label.'.log', 'a']], $pipes, $root);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot run the population contract.');
    }
    fclose($pipes[0]);
    $exit = proc_close($process);
    if (! is_file($junit)) {
        throw new RuntimeException('The test runner produced no JUnit observations.');
    }
    $xml = simplexml_load_file($junit);
    $cases = $xml === false ? [] : $xml->xpath('//testcase');
    if (! is_array($cases) || count($cases) !== 1) {
        throw new RuntimeException('Expected exactly one test case: '.$label);
    }
    $case = $cases[0];
    $name = 'it pins the complete integration fixture population to the registry independently of Faker support';
    $testFile = explode('::', (string) $case['file'])[0];
    if ((string) $case['name'] !== $name || realpath($testFile) !== realpath($tree.'/tests/Integration/IdentifierSamplesTest.php')) {
        throw new RuntimeException('The selected fixture assertion did not execute in the disposable tree: '.$label);
    }
    $suite = $xml->testsuite[0];
    $result = ['exit' => $exit, 'tests' => (int) $suite['tests'], 'assertions' => (int) $case['assertions'],
        'failures' => (int) $suite['failures'], 'errors' => (int) $suite['errors'], 'diagnostic' => $expectedFailure];
    $failures = $expectedFailure === null ? 0 : 1;
    if ($result['tests'] !== 1 || $result['assertions'] < 1 || $result['errors'] !== 0 || (int) $suite['skipped'] !== 0
        || $result['failures'] !== $failures || count($case->failure) !== $failures || $exit !== $failures) {
        throw new RuntimeException('Unexpected population test outcome: '.$label);
    }
    if ($expectedFailure !== null && (! str_starts_with((string) $case->failure, $name.$expectedFailure."\nFailed asserting")
        || (string) $case->failure['type'] !== 'PHPUnit\\Framework\\ExpectationFailedException')) {
        throw new RuntimeException('Expected the specific omission assertion: '.$label);
    }

    return $result;
}

/** @param array<string, array{bytes:string,mode:int}> $originals */
function restorePopulationFiles(array $originals): void
{
    foreach ($originals as $file => $original) {
        if (file_put_contents($file, $original['bytes']) !== strlen($original['bytes']) || ! chmod($file, $original['mode'])) {
            throw new RuntimeException('Cannot restore disposable file: '.$file);
        }
        clearstatcache(true, $file);
        if (file_get_contents($file) !== $original['bytes'] || (fileperms($file) & 07777) !== $original['mode']) {
            throw new RuntimeException('Disposable source bytes or mode differ after restoration: '.$file);
        }
    }
}

$fixture = $tree.'/tests/Integration/Fixtures/IdentifierSamples.php';
$manifest = $tree.'/resources/registry/manifest.generated.php';
$originals = [];
foreach ([$fixture, $manifest] as $file) {
    $source = $root.substr($file, strlen($tree));
    $bytes = file_get_contents($file);
    $mode = fileperms($file) & 07777;
    if ($bytes === false || $bytes !== file_get_contents($source) || $mode !== (fileperms($source) & 07777)) {
        throw new RuntimeException('The disposable source differs at startup: '.$file);
    }
    $originals[$file] = ['bytes' => $bytes, 'mode' => $mode];
}
$results = ['control' => runPopulationContract($root, $tree, $out, 'control')];
try {
    $pattern = '/^            \\\\Stdnum\\\\CH\\\\Ahv::class => .*\n/m';
    $changed = preg_replace($pattern, '', $originals[$fixture]['bytes'], 1, $count);
    if ($count !== 1 || $changed === null || $changed === $originals[$fixture]['bytes'] || preg_match($pattern, $changed) !== 0
        || file_put_contents($fixture, $changed) !== strlen($changed) || file_get_contents($fixture) !== $changed) {
        throw new RuntimeException('The missing-fixture fault did not apply exactly once.');
    }
    $results['missing_fixture'] = runPopulationContract($root, $tree, $out, 'missing-fixture', 'Missing fixture for ch.ahv (Stdnum\\CH\\Ahv).');
    restorePopulationFiles($originals);
    $results['fixture_restored'] = runPopulationContract($root, $tree, $out, 'fixture-restored');

    $entries = require $manifest;
    $keys = array_keys(array_column($entries, 'id'), 'ch.ahv', true);
    if (count($keys) !== 1 || $entries[$keys[0]]['class'] !== Stdnum\CH\Ahv::class) {
        throw new RuntimeException('Expected the intact ch.ahv selector mapped uniquely to the CH AHV class.');
    }
    array_splice($entries, $keys[0], 1);
    $changed = '<?php return '.var_export($entries, true).';';
    if ($changed === $originals[$manifest]['bytes'] || file_put_contents($manifest, $changed) !== strlen($changed)
        || file_get_contents($manifest) !== $changed || (require $manifest) !== $entries) {
        throw new RuntimeException('The registry selector removal did not reproduce the expected remaining rows.');
    }
    $results['missing_registry_entry'] = runPopulationContract($root, $tree, $out, 'missing-registry-entry', 'Missing registry selector ch.ahv (Stdnum\\CH\\Ahv).');
} finally {
    restorePopulationFiles($originals);
}
$results['restored'] = runPopulationContract($root, $tree, $out, 'restored');
file_put_contents($out.'/results.json', json_encode($results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL);
echo json_encode($results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
