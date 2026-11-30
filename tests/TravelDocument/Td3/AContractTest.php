<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\TravelDocument\Td3\TestData;
use Stdnum\TravelDocument\Td3;
use Stdnum\TravelDocument\Td3\DatePrecision;
use Stdnum\TravelDocument\Td3\InvalidTd3Exception;
use Stdnum\TravelDocument\Td3\InvalidTd3Reason;
use Stdnum\TravelDocument\Td3\MrzDate;

it('keeps supported TD3 operations total for official fictional specimens and typed rejection probes', function (): void {
    // Valid source-backed input must not crash any supported operation. In
    // particular, the nonthrowing probes must remain total for invalid strings.
    // The final assertion explicitly rejects every Throwable. Do not use a
    // negated exception matcher: it must never swallow a failed inner assertion.
    $failure = null;
    try {
        foreach ([
            TestData::LOWER, 'HA672242<6YTO5802254M9601086<<<<<<<<<<<<<<08',
            TestData::lower(optional: '<<<<<<<<<<<<<A'),
            TestData::lower(optional: '<<<<<<<<<<<<<B'),
            TestData::lower(optional: '<<<<<<<<<<<<<<', optionalDigit: '0'),
            TestData::lower(optional: '<<<<<<<<<<<<<<', optionalDigit: '<'),
        ] as $lower) {
            foreach ([new Td3(TestData::UPPER, $lower), Td3::parse(TestData::UPPER, $lower), Td3::tryParse(TestData::UPPER, $lower)] as $mrz) {
                expect($mrz)->toBeInstanceOf(Td3::class)->and($mrz->rawLines())->toBe([TestData::UPPER, $lower])
                    ->and($mrz->getDocumentCode())->toBe('PP')->and($mrz->hasHarmonizedDocumentCode())->toBeTrue()
                    ->and($mrz->getIssuingAuthority())->toBe('UTO')
                    ->and($mrz->getNameField())->toBe('ERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<')
                    ->and($mrz->getDocumentNumberField())->toBe(substr($lower, 0, 9))
                    ->and($mrz->getDocumentNumber())->toBe(rtrim(substr($lower, 0, 9), '<'))
                    ->and($mrz->getNationality())->toBe(substr($lower, 10, 3))
                    ->and($mrz->getBirthDate()->value())->toBe(substr($lower, 13, 6))
                    ->and($mrz->getBirthDate()->precision())->toBe(DatePrecision::Complete)
                    ->and($mrz->getSex())->toBe($lower[20])
                    ->and($mrz->getExpiryDate()->value())->toBe(substr($lower, 21, 6))
                    ->and($mrz->getExpiryDate()->precision())->toBe(DatePrecision::Complete)
                    ->and($mrz->getOptionalData())->toBe(substr($lower, 28, 14));
            }
            expect(Td3::check(TestData::UPPER, $lower))->toBeNull()->and(Td3::isValid(TestData::UPPER, $lower))->toBeTrue();
        }
        foreach ([
            '<<<<<<' => DatePrecision::Unknown, '74<<<<' => DatePrecision::Partial,
            '<<0812' => DatePrecision::Partial, '7<0812' => DatePrecision::Partial,
            '740<12' => DatePrecision::Partial, '74081<' => DatePrecision::Partial,
            '74<812' => DatePrecision::Partial, '<00229' => DatePrecision::Partial,
            '0<0229' => DatePrecision::Partial, '<<0<31' => DatePrecision::Partial,
            '<<0229' => DatePrecision::Partial, '000229' => DatePrecision::Complete,
            '000101' => DatePrecision::Complete,
        ] as $raw => $precision) {
            $direct = new MrzDate($raw);
            $lower = TestData::lower(birth: $raw);
            expect(Td3::check(TestData::UPPER, $lower))->toBeNull()
                ->and(Td3::isValid(TestData::UPPER, $lower))->toBeTrue();
            $parsed = Td3::parse(TestData::UPPER, $lower)->getBirthDate();
            expect($direct->value())->toBe($raw)->and($direct->precision())->toBe($precision)
                ->and($parsed->value())->toBe($raw)->and($parsed->precision())->toBe($precision);
        }
        $legacy = Td3::parse('P<'.substr(TestData::UPPER, 2), TestData::LOWER);
        expect($legacy->getDocumentCode())->toBe('P<')->and($legacy->hasHarmonizedDocumentCode())->toBeFalse();

        $invalid = [
            ['P', TestData::LOWER, InvalidTd3Reason::InvalidLength],
            [substr_replace(TestData::UPPER, ' ', 25, 1), TestData::LOWER, InvalidTd3Reason::InvalidCharacter],
            [substr_replace(TestData::UPPER, 'V', 0, 1), TestData::LOWER, InvalidTd3Reason::InvalidDocumentCode],
            [substr_replace(TestData::UPPER, '0', 2, 1), TestData::LOWER, InvalidTd3Reason::InvalidIssuingAuthority],
            [substr_replace(TestData::UPPER, '0', 3, 1), TestData::LOWER, InvalidTd3Reason::InvalidIssuingAuthority],
            [substr_replace(TestData::UPPER, '0', 4, 1), TestData::LOWER, InvalidTd3Reason::InvalidIssuingAuthority],
            [substr_replace(TestData::UPPER, '9', 5, 1), TestData::LOWER, InvalidTd3Reason::InvalidName],
            [TestData::UPPER, TestData::lower(nationality: 'UT0'), InvalidTd3Reason::InvalidNationality],
            [TestData::UPPER, TestData::lower(sex: 'X'), InvalidTd3Reason::InvalidSex],
            [TestData::UPPER, TestData::lower(birth: '010229'), InvalidTd3Reason::InvalidBirthDate],
            [TestData::UPPER, TestData::lower(expiry: '010229'), InvalidTd3Reason::InvalidExpiryDate],
        ];
        foreach ([9 => InvalidTd3Reason::InvalidDocumentNumberCheckDigit, 19 => InvalidTd3Reason::InvalidBirthDateCheckDigit,
            27 => InvalidTd3Reason::InvalidExpiryDateCheckDigit, 42 => InvalidTd3Reason::InvalidOptionalDataCheckDigit,
            43 => InvalidTd3Reason::InvalidCompositeCheckDigit] as $position => $reason) {
            $lower = substr_replace(TestData::LOWER, (string) (((int) TestData::LOWER[$position] + 1) % 10), $position, 1);
            $invalid[] = [TestData::UPPER, $position === 43 ? $lower : TestData::repairComposite($lower), $reason];
        }
        foreach ($invalid as [$upper, $lower, $reason]) {
            expect(Td3::check($upper, $lower))->toBe($reason)
                ->and(Td3::tryParse($upper, $lower))->toBeNull()->and(Td3::isValid($upper, $lower))->toBeFalse();
            foreach (['__construct', 'parse'] as $method) {
                try {
                    $method === '__construct' ? new Td3($upper, $lower) : Td3::parse($upper, $lower);
                    test()->fail('Invalid source data must produce the documented typed rejection.');
                } catch (InvalidTd3Exception $exception) {
                    expect($exception->reason)->toBe($reason)->and($exception->getPrevious())->toBeNull()
                        ->and($exception->getMessage())->not->toBeEmpty();
                }
            }
        }
    } catch (Throwable $caught) {
        $failure = $caught;
    }
    expect($failure)->toBeNull();
});

it('checks every month end against an independent Gregorian calendar witness', function (): void {
    // Part 3 §4.8 encodes a YYMMDD date. These witness years provide possible
    // Gregorian dates for each suffix; they do not resolve an MRZ to a century.
    $observations = 0;
    foreach ([0, 1, 2, 4, 10, 96] as $year) {
        for ($month = 1; $month <= 12; $month++) {
            foreach ([0, 28, 29, 30, 31, 32] as $day) {
                $raw = sprintf('%02d%02d%02d', $year, $month, $day);
                expect(MrzDate::isPossible($raw))->toBe(checkdate($month, $day, 2000 + $year));
                $observations++;
            }
        }
    }
    expect($observations)->toBe(432);
});
