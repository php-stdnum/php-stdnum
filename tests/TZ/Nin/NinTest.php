<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\TZ\Nin;

it('validates the qualified Nin field and its boundaries', function (): void {
    expect(class_exists(Nin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/tz-nin.json');
    expect($rows)->toHaveCount(61);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace('-', '', $row['input']) : null;
        expect(Outcome::of(fn () => Nin::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nin::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nin::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Nin::corroboration())->toBe([])
        ->and(method_exists(Nin::class, 'fake'))->toBeTrue();
});

it('preserves the Nin field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Nin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nin::class, '00000000000000004217', '00000000-00000-00042-17', '0000000000000000421X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nin::parse('00000000000000004217'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
