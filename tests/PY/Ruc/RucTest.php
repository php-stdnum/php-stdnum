<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\PY\Ruc;
use Stdnum\PY\RucFormat;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Ruc field and its boundaries', function (): void {
    expect(class_exists(Ruc::class))->toBeTrue();
    // The same historical body can arrive alone or with its nonzero verifier.
    foreach (['10B', '10B-9'] as $presentation) {
        try {
            $number = Ruc::tryParse($presentation);
            $formatted = $number?->format(RucFormat::Separated);
        } catch (TypeError) {
            test()->fail('A valid historical RUC must support parsing and explicit verifier formatting.');
        }
        expect($number?->compact())->toBe('10B')->and($formatted)->toBe('10B-9');
    }
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/py-ruc.json');
    expect($rows)->toHaveCount(354);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? explode('-', $row['input'])[0] : null;
        expect(Outcome::of(fn () => Ruc::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Ruc::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Ruc::tryParse($row['input'])?->compact()))->toBe($expected);
        if ($row['valid'] && str_contains($row['input'], '-')) {
            expect(Outcome::of(fn () => Ruc::parse($expected)->format(RucFormat::Separated)))->toBe($row['input']);
        }
    }
    expect(is_subclass_of(Ruc::class, BranchCorroborated::class))->toBeTrue()
        ->and(Ruc::corroboration())->toBe([Corroboration::Checksum])
        ->and(Ruc::parse('44444401')->corroborations())->toBe([])
        ->and(Ruc::parse('44444401-7')->corroborations())->toBe([Corroboration::Checksum])
        ->and(method_exists(Ruc::class, 'fake'))->toBeTrue();
});

it('preserves the Ruc field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Ruc::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ruc::class, '44444401', '44444401-7', '44444401-6', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Ruc::parse('44444401-7'));
    expect($properties)->toHaveCount(2)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
