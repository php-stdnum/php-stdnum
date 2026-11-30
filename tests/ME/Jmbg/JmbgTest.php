<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\ME\Jmbg;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified ME Jmbg field and its boundaries', function (): void {
    expect(class_exists(Jmbg::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/me-jmbg.json');
    expect($rows)->toHaveCount(69);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Jmbg::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Jmbg::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Jmbg::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Jmbg::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        ->and(method_exists(Jmbg::class, 'fake'))->toBeTrue();
});

it('preserves the ME Jmbg field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Jmbg::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Jmbg::class, '0101999210016', '0101999210016', '010199921001X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Jmbg::parse('0101999210016'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('corroborates each unambiguous Montenegrin control only on a match', function (): void {
    expect(class_exists(Jmbg::class))->toBeTrue();
    // MUP regulation 15/08 arts. 2–3. The first nine bodies cover remainders
    // 2–10. Further cases have nonzero data across the weighted positions.
    $qualified = ['0101999210059', '0101999210008', '0101999210067',
        '0101999210016', '0101999210075', '0101999210024', '0101999210083',
        '0101999210032', '0101999210091', '2708987259868', '1506973292352',
        '2812979289431', '0701008217031'];
    foreach ($qualified as $value) {
        foreach (range(0, 9) as $digit) {
            $number = Jmbg::parse(substr($value, 0, 12).$digit);
            expect($number->corroborations())->toBe($digit === (int) $value[12]
                ? [Corroboration::Checksum, Corroboration::EmbeddedDate]
                : [Corroboration::EmbeddedDate]);
        }
    }
    // Remainders zero and one cannot witness a current single-digit check.
    foreach (['010199921004', '010199921013'] as $body) {
        foreach (range(0, 9) as $digit) {
            expect(Jmbg::parse($body.$digit)->corroborations())->toBe([Corroboration::EmbeddedDate]);
        }
    }
});
