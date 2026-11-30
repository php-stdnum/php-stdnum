<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Describe the installed default generator on explicit source paths, without tests.
// Example: php tests/Integration/mutation_selection.php src/Algorithm src/Support
require dirname(__DIR__, 2).'/vendor/autoload.php';

$root = realpath(dirname(__DIR__, 2));
$paths = array_slice($argv, 1);
if ($paths === []) {
    throw new InvalidArgumentException('Supply explicit source paths to describe.');
}
foreach ($paths as $path) {
    $resolved = realpath($path);
    if ($resolved === false || ! str_starts_with($resolved, $root.'/src/')) {
        throw new InvalidArgumentException('Selection paths must exist under this package src/.');
    }
}
Pest\Support\Container::getInstance()->add(Psr\SimpleCache\CacheInterface::class, new Pest\Mutate\Cache\NullStore());
$mutators = Pest\Mutate\Mutators\Sets\DefaultSet::mutators();
sort($mutators);
$generator = new Pest\Mutate\Support\MutationGenerator();
$files = [];
foreach (Pest\Mutate\Support\FileFinder::files($paths, []) as $file) {
    $path = $file->getRealPath();
    if (isset($files[$path])) {
        throw new InvalidArgumentException('The selection repeats a source file.');
    }
    $files[$path] = [
        'source_sha256' => hash_file('sha256', $path),
        'unfiltered_default_mutants' => count($generator->generate($file, $mutators, [], [])),
    ];
}
echo json_encode([
    'php_version' => PHP_VERSION,
    'mutation_plugin' => Composer\InstalledVersions::getPrettyVersion('pestphp/pest-plugin-mutate'),
    'composer_lock_sha256' => hash_file('sha256', $root.'/composer.lock'),
    'default_mutator_classes' => count($mutators),
    'default_mutators' => $mutators,
    'files' => $files,
    'mutants' => array_sum(array_column($files, 'unfiltered_default_mutants')),
    'test_execution' => false,
    'additional_kill_credit' => 0,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
