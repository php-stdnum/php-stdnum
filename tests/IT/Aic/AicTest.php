<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\IT\Aic;
use Stdnum\IT\AicFormat;
use Stdnum\IT\InvalidAicException;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates AIFA package codes against independent decimal and barcode vectors', function (): void {
    expect(class_exists(Aic::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/it-aic.json');
    expect($rows)->toHaveCount(231);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Aic::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Aic::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Aic::tryParse($row['input']) instanceof Aic))->toBe($row['valid']);
    }
    expect(Aic::corroboration())->toBe([Corroboration::Checksum]);
});

it('preserves leading zeroes and translates the published AIFA presentation pairs', function (): void {
    expect(class_exists(Aic::class))->toBeTrue();
    foreach ([
        ['051436018', '1K1QHL'], ['051436032', '1K1QJ0'], ['051436057', '1K1QJT'],
        ['051436083', '1K1QKM'], ['000000000', '000000'], ['000000012', '00000D'],
    ] as [$decimal, $barcode]) {
        foreach ([$decimal, 'A'.$decimal, $barcode] as $input) {
            $number = Outcome::of(fn () => Aic::parse($input));
            expect($number)->toBeInstanceOf(Aic::class)->not->toBeInstanceOf(SensitiveIdentifier::class);
            expect($number->value)->toBe($decimal)->and($number->value())->toBe($decimal)
                ->and($number->compact())->toBe($decimal)->and($number->format())->toBe($decimal)
                ->and($number->format(AicFormat::Raw))->toBe($decimal)
                ->and($number->format(AicFormat::Base32))->toBe($barcode)
                ->and($number->format(AicFormat::Masked))->toBe('*********')
                ->and((string) $number)->toBe($decimal)->and($number->jsonSerialize())->toBe($decimal)
                ->and(json_decode(json_encode($number, JSON_THROW_ON_ERROR), true))->toBe($decimal);
        }
    }
    $oversize = str_repeat('9', 129);
    expect(Aic::check($oversize))->toBe(InputRejection::TooLarge);
    foreach (['A051436019', '1K1QHX', '051436019'] as $bad) {
        try {
            Aic::parse($bad);
            test()->fail('The control must reject an incorrect terminal digit.');
        } catch (InvalidAicException $exception) {
            expect($exception->reason)->toBe(GenericInvalidReason::InvalidChecksum)
                ->and($exception->value)->toBe($bad)->and($exception->getMessage())->not->toContain($bad);
        }
    }
});
