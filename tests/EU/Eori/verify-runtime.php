<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

require dirname(__DIR__, 3).'/vendor/autoload.php';

use Stdnum\EU\Eori;

$checks = 0;
$verify = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$native = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, 512, JSON_THROW_ON_ERROR);
$faker = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, 512, JSON_THROW_ON_ERROR);
$verify(count($native['rows']) === 8942 && count($faker['rows']) === 2009, 'Independent populations must execute in full.');
foreach ($native['rows'] as $row) {
    $reason = Eori::check($row['input']);
    $verify($reason?->value === $row['reason'], 'Independent reason must match.');
    $verify(Eori::tryParse($row['input'])?->compact() === $row['compact'], 'Independent canonical value must match.');
}
foreach ($faker['rows'] as $row) {
    foreach (['GB', 'XI'] as $prefix) {
        $value = Eori::fake(prefix: $prefix, seed: $row['seed']);
        $verify($value->compact() === $prefix.$row['body'], 'Independent twelve draw value must match.');
    }
    $verify(Eori::fake(seed: $row['seed'])->compact() === 'GB'.$row['body'], 'Default issuer must match.');
}
$source = (new ReflectionClass(Eori::class))->getFileName();
$verify(realpath($source) === dirname(__DIR__, 3).'/src/EU/Eori.php', 'The actual local validator tree must execute.');
echo json_encode(['passed' => true, 'checks' => $checks, 'php' => PHP_VERSION, 'source' => realpath($source), 'source_sha256' => hash_file('sha256', $source)], JSON_THROW_ON_ERROR).PHP_EOL;
