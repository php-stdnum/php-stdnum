<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Resolve selections through the installed plugin, including its actual ignore semantics.
require $argv[1].'/vendor/autoload.php';

use Pest\Mutate\Mutators\Sets\DefaultSet;
use Pest\Mutate\Support\Configuration\CliConfiguration;
use Pest\Mutate\Support\FileFinder;

$default = DefaultSet::mutators();
sort($default);
$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$output = [];
foreach ($rows as $row) {
    $config = new CliConfiguration();
    if (isset($row['mutators'])) {
        [$option, $set] = explode('=', $row['mutators'], 2);
        match ($option) {
            '--mutator' => $config->mutator(explode(',', $set)),
            '--except' => $config->except(explode(',', $set)),
        };
    }
    $resolved = $config->toArray();
    $mutators = array_values(array_diff($resolved['mutators'] ?? $default, $resolved['excluded_mutators'] ?? []));
    sort($mutators);
    $files = [];
    foreach (FileFinder::files($row['paths'], $row['ignore']) as $file) {
        $files[] = substr($file->getRealPath(), strlen(getcwd()) + 1);
    }
    sort($files);
    $output[] = ['files' => $files, 'mutators' => $mutators];
}
echo json_encode(['default' => $default, 'rows' => $output], JSON_THROW_ON_ERROR);
