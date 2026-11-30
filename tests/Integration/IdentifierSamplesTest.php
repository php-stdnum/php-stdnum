<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\InvalidNumberException;
use Stdnum\Registry\ManifestGenerator;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Integration\Fixtures\FixturePopulation;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

it('pins the complete integration fixture population to the registry independently of Faker support', function (): void {
    $declarations = (new ManifestGenerator())->generate(dirname(__DIR__, 2).'/src');
    $samples = array_keys(IdentifierSamples::all());
    $issues = FixturePopulation::diff($declarations, Registry::all(), $samples);
    expect($issues)->toBe([], implode("\n", $issues));

    sort($samples);
    $withoutFakers = array_values(array_filter($samples, static fn (string $class): bool => ! is_a($class, Fakeable::class, true)));
    expect($withoutFakers)->toBe([
        Stdnum\CH\Ahv::class,
        Stdnum\ET\Fin::class,
        Stdnum\Global\Bitcoin::class,
        Stdnum\Global\CasRn::class,
        Stdnum\Global\Eic::class,
        Stdnum\Global\Meid::class,
        Stdnum\JP\IndividualNumber::class,
        Stdnum\KR\Rrn::class,
        Stdnum\NG\TaxId::class,
        Stdnum\OM\Passport::class,
        Stdnum\SG\Fin::class,
        Stdnum\SG\Nric::class,
    ]);
});

it('runs independent valid invalid and normalization specimens through every selected codec', function (): void {
    $executed = 0;
    foreach (IdentifierSamples::all() as $class => $sample) {
        $codec = new IdentifierCodec($class, now: IdentifierSamples::now());
        expect($codec->parse($sample['valid']))->toBeInstanceOf($class)
            ->and($codec->parse($sample['valid'])->compact())->toBe($sample['canonical'])
            ->and($codec->parse($sample['normalized'])->compact())->toBe($sample['canonical'])
            ->and($codec->check($sample['valid']))->toBeNull()
            ->and($codec->check($sample['invalid']))->not->toBeNull();
        expect(fn () => $codec->parse($sample['invalid']))->toThrow(InvalidNumberException::class);
        $executed++;
    }

    expect($executed)->toBe(count(Registry::all()));
});

it('preserves leading zeros and exceptional accepted formats in the shared fixture contract', function (): void {
    $zeroCount = 0;
    foreach (IdentifierSamples::all() as $class => $sample) {
        if (str_starts_with($sample['canonical'], '0')) {
            expect((new IdentifierCodec($class, now: IdentifierSamples::now()))->parse($sample['valid'])->compact())->toBe($sample['canonical']);
            $zeroCount++;
        }
    }
    expect($zeroCount)->toBe(194);

    $executed = 0;
    foreach (IdentifierSamples::exceptional() as $sample) {
        $codec = new IdentifierCodec($sample['class'], options: $sample['options'], now: IdentifierSamples::now());
        expect($codec->parse($sample['value'])->compact())->toBe($sample['canonical']);
        $executed++;
    }
    expect($executed)->toBe(22);
});

it('revalidates each shared temporal specimen under both reference instants', function (): void {
    $classes = [];
    $executed = 0;
    foreach (IdentifierSamples::temporal() as $sample) {
        $on = new DateTimeImmutable($sample['birth'], new DateTimeZone('UTC'));
        $before = new IdentifierCodec($sample['class'], now: $on->modify('-1 day'));
        $after = new IdentifierCodec($sample['class'], now: $on);
        expect($before->check($sample['value']))->not->toBeNull()
            ->and($after->check($sample['value']))->toBeNull();
        $typed = $after->parse($sample['value']);
        expect(fn () => $before->parse($typed))->toThrow(InvalidNumberException::class);
        $classes[] = $sample['class'];
        $executed++;
    }
    $expected = [];
    foreach (Registry::all() as $entry) {
        foreach ((new ReflectionMethod($entry['class'], 'parse'))->getParameters() as $parameter) {
            if ($parameter->getName() === 'now') {
                $expected[] = $entry['class'];
            }
        }
    }
    sort($expected);
    $classes = array_values(array_unique($classes));
    sort($classes);
    expect($executed)->toBe(26)->and($classes)->toBe($expected);
});
