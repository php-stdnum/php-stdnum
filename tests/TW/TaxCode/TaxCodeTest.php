<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\TW\InvalidTaxCodeException;
use Stdnum\TW\TaxCode;

it('validates both Taiwanese tax-code routes and preserves their dates and name letters', function (): void {
    expect(class_exists(TaxCode::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/tw-tax-code.json');
    $now = new DateTimeImmutable('2026-06-15 12:00:00 UTC');
    // Both date representations must be callable through the non-throwing probe.
    expect(fn () => TaxCode::check('9000229', now: $now))->not->toThrow(TypeError::class);
    expect(fn () => TaxCode::check('20000229QX', now: $now))->not->toThrow(TypeError::class);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? strtoupper($row['input']) : null;
        expect(Outcome::of(fn () => TaxCode::check($row['input'], now: $now)))->toBe($reason)
            ->and(Outcome::of(fn () => TaxCode::isValid($row['input'], now: $now)))->toBe($row['valid'])
            ->and(Outcome::of(fn () => TaxCode::tryParse($row['input'], now: $now)?->compact()))->toBe($expected);
    }
    expect(TaxCode::corroboration())->toBe([Corroboration::EmbeddedDate])
        ->and(method_exists(TaxCode::class, 'fake'))->toBeTrue();

    // The reference is a civil day. Its zone is ahead of UTC at this instant.
    $localDay = new DateTimeImmutable('2000-02-29 00:01:00+14:00');
    expect(TaxCode::parse('20000229QX', now: $localDay)->value())->toBe('20000229QX')
        ->and(TaxCode::check('20000301QX', now: $localDay))->toBe(GenericInvalidReason::InvalidDate)
        ->and(TaxCode::isValid('20000301QX', now: $localDay))->toBeFalse()
        ->and(TaxCode::tryParse('20000301QX', now: $localDay))->toBeNull()
        ->and(fn () => TaxCode::parse('20000301QX', now: $localDay))->toThrow(InvalidTaxCodeException::class)
        ->and(TaxCode::check('9501231', now: $localDay))->toBeNull()
        ->and(TaxCode::check('99991231ZZ'))->toBe(GenericInvalidReason::InvalidDate);
});

it('masks both forms of the Taiwanese personal tax code on every implicit surface', function (): void {
    expect(class_exists(TaxCode::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(TaxCode::class, '20000229QX', '20000229qX', '20000229Q0', GenericInvalidReason::InvalidFormat)))->toBeNull()
        ->and(Outcome::of(fn () => Disclosure::verify(TaxCode::class, '9000229', '9000229', '9010229', GenericInvalidReason::InvalidDate)))->toBeNull();
    $properties = array_values((array) TaxCode::parse('9000229'));
    expect($properties)->toHaveCount(2)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
