<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Required head-only scope measurement for an enum case absent from the base.
// Every candidate comes from the actual complete Registry and ordinary Probe.
$root = realpath($argv[1] ?? '');
$input = $argv[2] ?? '';
$value = $argv[3] ?? '';
$output = $argv[4] ?? '';
if ($root === false || $output === '' || ! is_file($input)) {
    throw new RuntimeException('Provide a physical tree, full corpus, added kind and capture path.');
}
require $root.'/vendor/autoload.php';
require __DIR__.'/../Probe.php';
$kind = Stdnum\Kind::tryFrom($value);
$corpus = json_decode(file_get_contents($input), true, flags: JSON_THROW_ON_ERROR);
if ($kind === null || ! is_array($corpus) || ! array_is_list($corpus) || $corpus === []
    || count(array_filter($corpus, 'is_string')) !== count($corpus)
    || count(array_unique($corpus, SORT_STRING)) !== count($corpus)) {
    throw new RuntimeException('The added-scope population is absent or malformed.');
}
$entries = Stdnum\Registry\Registry::all();
$paths = [];
foreach ($entries as $entry) {
    $path = realpath((new ReflectionClass($entry['class']))->getFileName());
    if ($path === false || ! str_starts_with($path, $root.'/src/')) {
        throw new RuntimeException('The complete added-scope Registry loaded foreign native code.');
    }
    $paths[$entry['class']] = ['path' => $path, 'sha256' => hash_file('sha256', $path)];
}
putenv('STDNUM_PROJECT_OBSERVATIONS');
putenv('STDNUM_COMPARE_GLOBAL_SCOPE');
putenv('STDNUM_COMPARE_KIND_VALUES='.json_encode([$value], JSON_THROW_ON_ERROR));
$stream = fopen($output, 'wb');
if ($stream === false) {
    throw new RuntimeException('Cannot open the added-scope capture.');
}
$count = Stdnum\Tests\Differential\Probe::detectionSurface($corpus, $stream);
fclose($stream);
$expected = 2 * (count($corpus) + 1);
if ($count !== $expected) {
    throw new RuntimeException('The complete added-scope producer is incomplete.');
}
echo json_encode(['schema' => 1, 'kind' => $value, 'inputs' => count($corpus),
    'observations' => $count, 'expected' => $expected, 'registry_count' => count($entries),
    'native_source_paths' => $paths, 'kind_values' => array_map(static fn (Stdnum\Kind $case): string => $case->value, Stdnum\Kind::cases()),
    'scope_classes' => array_column(Stdnum\Detection\Scope::kind($kind)->resolve(), 'class'),
    'capture_sha256' => hash_file('sha256', $output)], JSON_THROW_ON_ERROR), "\n";
