<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidIsilException;
use Stdnum\Global\Isil;
use Stdnum\Global\IsilFormat;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the independent Isil corpus through its public entry points', function (): void {
    expect(class_exists(Isil::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-isil.json');
    expect($rows)->toHaveCount(47);
    foreach ($rows as $row) {
        $raw = $row['input'];
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Isil::check($raw)))->toBe($reason)
            ->and(Outcome::of(fn () => Isil::isValid($raw)))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Isil::tryParse($raw) !== null))->toBe($row['valid']);
    }
    expect(method_exists(Isil::class, 'fake'))->toBeTrue();
});

it('preserves the ISIL unit exactly and normalizes only its prefix', function (): void {
    expect(class_exists(Isil::class))->toBeTrue();
    foreach (['ISIL fi-Qx07' => 'FI-Qx07', 'a-000' => 'A-000', 'Fi-Ht' => 'FI-Ht',
        'Fi-HT' => 'FI-HT', 'ISIL kr-00011000000001' => 'KR-00011000000001'] as $raw => $canonical) {
        foreach ([new Isil($raw), Isil::parse($raw), Isil::tryParse($raw)] as $number) {
            expect($number->value())->toBe($canonical)->and($number->compact())->toBe($canonical)
                ->and($number->format())->toBe($canonical)->and($number->format(IsilFormat::Raw))->toBe($canonical)
                ->and($number->format(IsilFormat::Printed))->toBe('ISIL '.$canonical)
                ->and($number->format(IsilFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
                ->and((string) $number)->toBe($canonical)->and($number->jsonSerialize())->toBe($canonical)
                ->and(json_decode(json_encode($number, JSON_THROW_ON_ERROR), true))->toBe($canonical);
        }
    }
    foreach (['ISIL 1A-000' => GenericInvalidReason::InvalidFormat,
        'ISIL DE-000000000000' => GenericInvalidReason::InvalidLength,
        str_repeat('Q', 129) => \Stdnum\InputRejection::TooLarge] as $invalid => $reason) {
        expect(Isil::check($invalid))->toBe($reason)
            ->and(Isil::tryParse($invalid))->toBeNull()->and(Isil::isValid($invalid))->toBeFalse();
        try {
            Isil::parse($invalid);
            test()->fail('ISIL must reject the invalid spelling.');
        } catch (InvalidIsilException $exception) {
            expect($exception->reason)->toBe($reason)->and($exception->getMessage())->not->toBe('')->not->toContain($invalid);
            if (strlen($invalid) < 129) {
                expect($exception->value)->toBe($invalid);
            }
        }
    }
    expect(Isil::corroboration())->toBe([]);
});
