<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Differential\IncrementPartition;

it('checks the last baseline contract in the real increment entry point', function (int $count, bool $unchanged = false, bool $newFaker = false): void {
    $work = sys_get_temp_dir().'/stdnum-increment-'.bin2hex(random_bytes(8));
    mkdir($work);
    try {
        foreach (['base' => $count, 'head' => $unchanged ? $count : $count + 1] as $side => $size) {
            $root = $work.'/'.$side;
            mkdir($root.'/src/Registry', 0700, true);
            mkdir($root.'/tests/Integration/Fixtures', 0700, true);
            $rows = [];
            $declarations = '';
            if ($newFaker) {
                mkdir($root.'/src/Contract');
                file_put_contents($root.'/src/Contract/Fakeable.php', '<?php namespace Stdnum\Contract; interface Fakeable { public static function fake(): static; }');
            }
            for ($i = 1; $i <= $size; $i++) {
                $rows[] = ['class' => 'Stdnum\\T'.$i, 'id' => 'xx.t'.$i, 'name' => ($side === 'head' && $i === $count) ? 'changed' : 'original'];
                $capability = $newFaker && $side === 'head' && $i === 1;
                $implements = $capability ? ' implements \Stdnum\Contract\Fakeable' : '';
                $method = $capability ? 'public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?\DateTimeImmutable $now = null): static { return new static(); }' : '';
                $declarations .= "final class T{$i}{$implements} { public function value(): string { return 'x'; } {$method} }\n";
            }
            file_put_contents(
                $root.'/src/Registry/Registry.php',
                '<?php namespace Stdnum; '.$declarations.' namespace Stdnum\\Registry; final class Registry { public static function all(): array { return '.var_export($rows, true).'; } }'
            );
            file_put_contents($root.'/src/Kind.php', '<?php namespace Stdnum; enum Kind: string { case PostalRouting = "postal_routing"; }');
            file_put_contents(
                $root.'/tests/Integration/Fixtures/IdentifierSamples.php',
                '<?php namespace Stdnum\\Tests\\Integration\\Fixtures; final class IdentifierSamples { public static function all(): array { return []; } }'
            );
        }
        $process = proc_open(
            [PHP_BINARY, __DIR__.'/passport-increment.php', $work.'/base', $work.'/head', $work.'/summary.json', $unchanged ? '--unchanged-registry' : 'xx.t'.($count + 1), ...($newFaker ? ['--new-fakers=xx.t1'] : [])],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            env_vars: array_merge(getenv(), ['STDNUM_VERIFY_WORKSPACE' => $work])
        );
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        expect(proc_close($process))->not->toBe(0)
            ->and($output)->toContain('A baseline metadata row or public method signature changed.')
            ->and(is_file($work.'/summary.json'))->toBeFalse();
    } finally {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($work);
    }
})->with([512, 513, 543, 579, [582, true], [7, true, true]]);

it('partitions all inputs within the original work budget as the registry grows', function (int $types, int $width): void {
    $inputs = array_map(strval(...), range(0, 2500));
    $parts = (int) ceil(count($inputs) / $width);
    $seen = [];
    for ($part = 1; $part <= $parts; $part++) {
        [$selected, $limit] = IncrementPartition::select($inputs, $types, $part.'/'.$parts);
        expect($limit)->toBe($width)->and(count($selected) * $types)->toBeLessThanOrEqual(524288);
        $seen = [...$seen, ...$selected];
        expect($selected)->toBe(array_map(strval(...), range($part - 1, count($inputs) - 1, $parts)));
    }
    sort($seen, SORT_NUMERIC);
    expect($seen)->toBe($inputs)
        ->and(fn () => IncrementPartition::select($inputs, $types, '1/'.($parts - 1)))->toThrow(RuntimeException::class, 'at least '.$parts);
})->with([[512, 1024], [513, 1022], [543, 965], [579, 905], [2049, 255]]);

it('retains every input at the budget and refuses malformed or impossible partitions', function (): void {
    $inputs = array_map(strval(...), range(1, 1024));
    expect(IncrementPartition::select($inputs, 512, false))->toBe([$inputs, 1024])
        ->and(fn () => IncrementPartition::select($inputs, 513, false))->toThrow(RuntimeException::class, 'at least 2')
        ->and(fn () => IncrementPartition::select($inputs, 524289, false))->toThrow(RuntimeException::class, 'single input');
    foreach (['0/2', '3/2', '01/2', '1/0', '1/9999999999999999999999', '1/1025', "1/2\n"] as $invalid) {
        expect(fn () => IncrementPartition::select($inputs, 543, $invalid))->toThrow(RuntimeException::class, 'partition');
    }
});

it('only permits the exact scoped native Faker addition and preserves every existing contract', function (): void {
    expect(class_exists(\Stdnum\Tests\Differential\IncrementFakers::class))->toBeTrue();
    $original = ['value' => [ReflectionMethod::IS_PUBLIC, 'string', false, []]];
    $parameters = [
        ['seed', '?int', null, true, false, false, [[SensitiveParameter::class, []]]],
        ['now', '?DateTimeImmutable', null, true, false, false, [[SensitiveParameter::class, []]]],
    ];
    $added = ['fake' => [ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_STATIC, 'static', false, $parameters], ...$original];
    $interfaces = [JsonSerializable::class];
    $more = [...$interfaces, \Stdnum\Contract\Fakeable::class];
    $matches = \Stdnum\Tests\Differential\IncrementFakers::contractsMatch(...);
    expect($matches($original, $interfaces, $added, $more, true))->toBeTrue()
        ->and($matches($original, $interfaces, $added, $more, false))->toBeFalse()
        ->and($matches($original, $interfaces, $added, $interfaces, true))->toBeFalse()
        ->and($matches($added, $more, $added, $more, true))->toBeFalse()
        ->and($matches($original, $interfaces, $original, $interfaces, true))->toBeFalse()
        ->and($matches($original, $interfaces, $added, [\Stdnum\Contract\Fakeable::class], true))->toBeFalse()
        ->and($matches($original, $interfaces, $added + ['extra' => []], $more, true))->toBeFalse()
        ->and($matches($added, $more, $added, $more, false))->toBeTrue();
    $wrong = $added;
    $wrong['fake'][3][0][0] = 'renamedSeed';
    expect($matches($original, $interfaces, $wrong, $more, true))->toBeFalse();
    $wrong = $added;
    $wrong['fake'][3][1][6] = [];
    expect($matches($original, $interfaces, $wrong, $more, true))->toBeFalse();
    $wrong = $added;
    $wrong['value'][1] = 'int';
    expect($matches($original, $interfaces, $wrong, $more, true))->toBeFalse();
});

it('preserves existing generation records and new Faker parser and assignment policies', function (): void {
    $entries = [['id' => 'xx.old', 'class' => 'Old'], ['id' => 'xx.new', 'class' => 'New']];
    $old = ['rows' => [
        $entries[0] + ['fakeable' => true, 'construction_subset' => 'original'],
        $entries[1] + ['fakeable' => false, 'missing_generation_reason' => 'deferred', 'quality_levels' => [],
            'parser_acceptance' => 'original', 'source_reference' => 'same', 'assignment' => ['issued' => false], 'delegate_profiles' => []],
    ]];
    $new = $old;
    $new['rows'][1]['fakeable'] = true;
    $new['rows'][1]['missing_generation_reason'] = null;
    $new['rows'][1]['quality_levels'] = ['LEXICAL_ONLY'];
    $matches = static fn (array $candidate): bool => \Stdnum\Tests\Differential\IncrementFakers::metadataMatch($old, $candidate, $entries, ['Old'], ['xx.new'], [], [], []);
    expect($matches($new))->toBeTrue()->and($matches($old))->toBeFalse();
    foreach (['class' => 'Wrong', 'parser_acceptance' => 'changed', 'source_reference' => 'other',
        'assignment' => ['issued' => true], 'missing_generation_reason' => 'still blocked', 'quality_levels' => []] as $key => $fault) {
        $changed = $new;
        $changed['rows'][1][$key] = $fault;
        expect($matches($changed))->toBeFalse();
    }
    $new['rows'][0]['construction_subset'] = 'changed';
    expect($matches($new))->toBeFalse();
});
