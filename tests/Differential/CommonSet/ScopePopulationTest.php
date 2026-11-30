<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Differential\Probe;

it('selects explicit comparison scope observations without changing the actual Registry', function (): void {
    $prior = getenv('STDNUM_COMPARE_KIND_VALUES');
    $before = Stdnum\Registry\Registry::all();
    putenv('STDNUM_COMPARE_KIND_VALUES=["security"]');
    $stream = fopen('php://temp', 'w+');
    try {
        $count = Probe::detectionSurface(['#'], $stream);
        rewind($stream);
        $rows = explode("\n", trim(stream_get_contents($stream)));
        expect($count)->toBe(4)->and($rows)->toHaveCount(4)
            ->and(str_starts_with($rows[0], "RESOLVE\teverything\t"))->toBeTrue()
            ->and(str_starts_with($rows[1], "RESOLVE\tkind:security\t"))->toBeTrue()
            ->and(Stdnum\Registry\Registry::all())->toBe($before);
    } finally {
        fclose($stream);
        putenv($prior === false ? 'STDNUM_COMPARE_KIND_VALUES' : 'STDNUM_COMPARE_KIND_VALUES='.$prior);
    }
});

it('rejects a malformed explicit comparison scope population before observing values', function (string $encoded): void {
    $prior = getenv('STDNUM_COMPARE_KIND_VALUES');
    putenv('STDNUM_COMPARE_KIND_VALUES='.$encoded);
    $stream = fopen('php://temp', 'w+');
    try {
        expect(fn () => Probe::detectionSurface(['#'], $stream))->toThrow(RuntimeException::class);
    } finally {
        fclose($stream);
        putenv($prior === false ? 'STDNUM_COMPARE_KIND_VALUES' : 'STDNUM_COMPARE_KIND_VALUES='.$prior);
    }
})->with(['[]', '["security","security"]', '["unknown"]', '[42]', '{"key":"security"}', 'null']);

it('preserves every kind and both distinct public identity scheme selections', function (): void {
    $values = array_map(static fn (Stdnum\Kind $kind): string => $kind->value, Stdnum\Kind::cases());
    expect($values)->toBe([
        'person', 'company', 'tax', 'vat', 'bank', 'security', 'product', 'recording', 'musical_work', 'public_identity', 'audiovisual_work', 'object', 'customs', 'document', 'postal_routing', 'economic_activity',
    ]);
    $kind = Stdnum\Kind::from('public_identity');
    $selected = Stdnum\Detection\Scope::kind($kind)->resolve();
    expect(array_column($selected, 'class'))->toBe([Stdnum\Global\Isil::class, Stdnum\Global\Isni::class, Stdnum\Global\Orcid::class, Stdnum\Global\Ror::class, Stdnum\NL\Brin::class])
        ->and(array_column(Stdnum\Detection\Scope::global()->resolve(), 'class'))->toContain(Stdnum\Global\Isni::class, Stdnum\Global\Orcid::class);
});

it('selects both distinct audiovisual work identifier classes without changing existing scopes', function (): void {
    expect(array_column(Stdnum\Detection\Scope::kind(Stdnum\Kind::AudiovisualWork)->resolve(), 'class'))->toBe([
        Stdnum\Global\Isan::class, Stdnum\Global\Visan::class,
    ]);
});
