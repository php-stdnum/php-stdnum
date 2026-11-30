<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FI\Veronumero;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Veronumero field and its boundaries', function (): void {
    expect(class_exists(Veronumero::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/fi-veronumero.json');
    expect($rows)->toHaveCount(47);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Veronumero::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Veronumero::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Veronumero::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Veronumero::corroboration())->toBe([])
        ->and(method_exists(Veronumero::class, 'fake'))->toBeTrue();
});

it('preserves the Veronumero field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Veronumero::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Veronumero::class, '000000000017', '000000000017', '00000000001X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Veronumero::parse('000000000017'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('samples the Finnish Tax Administration file examples using one portable draw', function (): void {
    expect(class_exists(Veronumero::class))->toBeTrue();
    $last = [-1 => 8, 0 => 2, 1 => 6, 2 => 7, 6 => 5, 7 => 0, 18 => 3, 42 => 6, 2147483647 => 4];
    foreach ($last as $seed => $digit) {
        expect(Outcome::of(fn () => Veronumero::fake(seed: $seed)->compact()))->toBe('99999999999'.$digit)
            ->and(Outcome::of(fn () => Veronumero::fake(seed: $seed, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe('99999999999'.$digit);
    }
});
