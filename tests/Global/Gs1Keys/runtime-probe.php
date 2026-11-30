<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

require dirname(__DIR__, 3).'/vendor/autoload.php';

$request = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$result = ['php' => PHP_VERSION, 'sources' => [], 'native' => [], 'faker' => []];
foreach (['gln' => Stdnum\Global\Gln::class, 'sscc' => Stdnum\Global\Sscc::class] as $id => $class) {
    $path = (new ReflectionClass($class))->getFileName();
    $result['sources'][$id] = ['class' => $class, 'path' => realpath($path), 'sha256' => hash_file('sha256', $path)];
}
foreach ($request['native'] as $row) {
    $class = $row['id'] === 'gln' ? Stdnum\Global\Gln::class : Stdnum\Global\Sscc::class;
    $value = $class::tryParse($row['value']);
    $result['native'][] = ['compact' => $value?->compact(), 'reason' => $class::check($row['value'])?->value];
}
foreach ($request['faker'] as $row) {
    $class = $row['id'] === 'gln' ? Stdnum\Global\Gln::class : Stdnum\Global\Sscc::class;
    $seed = (int) $row['seed'];
    $number = $class::fake(seed: $seed);
    $result['faker'][] = ['compact' => $number->compact(), 'closure' => $class::parse($number->compact())->compact()];
}
echo json_encode($result, JSON_THROW_ON_ERROR);
