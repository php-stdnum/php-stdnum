<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\EU\Banknote;
use Stdnum\EU\BanknoteFormat;
use Stdnum\EU\InvalidBanknoteException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the authority-derived Banknote corpus through each entry point', function (): void {
    expect(class_exists(Banknote::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/eu-banknote.json');
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Banknote::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Banknote::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Banknote::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Banknote::corroboration())->toBe([Corroboration::RegionTable])
        ->and(method_exists(Banknote::class, 'fake'))->toBeTrue();
});

it('preserves the public Banknote canonical and presentation surfaces', function (): void {
    expect(class_exists(Banknote::class))->toBeTrue();
    foreach ([['S00000004795', 'S00000004795'], ['VA0750485684', 'VA0750485684']] as [$input, $expected]) {
        $number = Banknote::parse($input);
        expect($number->value)->toBe($expected)->and($number->value())->toBe($expected)
            ->and($number->compact())->toBe($expected)->and($number->format())->toBe($expected)
            ->and($number->format(BanknoteFormat::Raw))->toBe($expected)
            ->and($number->format(BanknoteFormat::Masked))->toBe(str_repeat('*', strlen($expected)))
            ->and((string) $number)->toBe($expected)->and($number->jsonSerialize())->toBe($expected)
            ->and(json_decode(json_encode($number, JSON_THROW_ON_ERROR), true))->toBe($expected);
    }
    foreach (['!' => GenericInvalidReason::InvalidFormat, '1234567' => GenericInvalidReason::InvalidLength,
        'AA0750485684' => GenericInvalidReason::InvalidComponent, str_repeat('9', 129) => InputRejection::TooLarge] as $input => $reason) {
        $input = (string) $input;
        expect(Banknote::check($input))->toBe($reason)->and(Banknote::tryParse($input))->toBeNull()
            ->and(Banknote::isValid($input))->toBeFalse();
        try {
            new Banknote($input);
            test()->fail('Invalid Banknote accepted.');
        } catch (InvalidBanknoteException $error) {
            expect($error->reason)->toBe($reason)->and($error->getMessage())->not->toBe('')->not->toContain($input);
            if (strlen($input) <= 128) {
                expect($error->value)->toBe($input);
            }
        }
    }
});
