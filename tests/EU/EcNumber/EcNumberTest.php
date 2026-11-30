<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\EU\EcNumber;
use Stdnum\EU\EcNumberFormat;
use Stdnum\EU\InvalidEcNumberException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the EC inventories and historical ELINCS control', function (): void {
    expect(class_exists(EcNumber::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/eu-ecnumber.json');
    expect($rows)->toHaveCount(475);
    foreach ($rows as $row) {
        $input = $row['input'];
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => EcNumber::check($input)))->toBe($reason)
            ->and(Outcome::of(fn () => EcNumber::isValid($input)))->toBe($row['valid'])
            ->and(Outcome::of(fn () => EcNumber::tryParse($input) !== null))->toBe($row['valid']);
    }
    expect(EcNumber::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(EcNumber::class, 'fake'))->toBeTrue();
});

it('presents a public EC number in its inventory grouping', function (): void {
    expect(class_exists(EcNumber::class))->toBeTrue();
    foreach (['200-001-8', '2000018'] as $value) {
        foreach ([new EcNumber($value), EcNumber::parse($value), EcNumber::tryParse($value)] as $number) {
            expect($number)->toBeInstanceOf(EcNumber::class)
                ->and($number->value())->toBe('200-001-8')->and($number->compact())->toBe('200-001-8')
                ->and($number->format())->toBe('200-001-8')->and($number->format(EcNumberFormat::Raw))->toBe('200-001-8')
                ->and($number->format(EcNumberFormat::Masked))->toBe('*********')
                ->and((string) $number)->toBe('200-001-8')->and($number->jsonSerialize())->toBe('200-001-8')
                ->and(json_encode($number))->toBe('"200-001-8"');
        }
    }
    foreach (['40000X' => GenericInvalidReason::InvalidFormat, '012345' => GenericInvalidReason::InvalidLength,
        '100-000-1' => GenericInvalidReason::InvalidComponent, '418-070-0' => GenericInvalidReason::InvalidChecksum,
        str_repeat('0', 129) => InputRejection::TooLarge] as $spelling => $reason) {
        expect(EcNumber::check($spelling))->toBe($reason);
        expect(fn () => EcNumber::parse($spelling))->toThrow(function (InvalidEcNumberException $e) use ($spelling, $reason): void {
            expect($e->reason)->toBe($reason)->and($e->getMessage())->not->toBe('')->not->toContain($spelling);
            if (strlen($spelling) <= 128) {
                expect($e->value)->toBe($spelling);
            }
        });
    }
});
