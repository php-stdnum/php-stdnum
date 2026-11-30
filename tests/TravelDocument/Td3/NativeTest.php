<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\InvalidReason;
use Stdnum\Registry\Registry;
use Stdnum\Tests\TravelDocument\Td3\TestData;
use Stdnum\TravelDocument\Td3;
use Stdnum\TravelDocument\Td3\DatePrecision;
use Stdnum\TravelDocument\Td3\InvalidTd3Exception;
use Stdnum\TravelDocument\Td3\InvalidTd3Reason;
use Stdnum\TravelDocument\Td3\MrzDate;

it('qualifies the independent numeric oracle with literal ICAO Part 3 examples', function (): void {
    // P3 Appendix A examples 1 and 2 print the sums 103 and 125.
    expect(TestData::digit('520727'))->toBe('3')->and(TestData::digit('AB2134<<<'))->toBe('5');
    // P3 Appendix A example 3 prints the sum 448 and composite 8.
    $lower = 'HA672242<6YTO5802254M9601086<<<<<<<<<<<<<<08';
    expect(strlen($lower))->toBe(44)->and(TestData::composite($lower))->toBe('8')
        ->and(TestData::lower())->toBe(TestData::LOWER);
    $parsed = Td3::parse(TestData::UPPER, $lower);
    expect($parsed->getDocumentNumberField())->toBe('HA672242<')->and($parsed->getDocumentNumber())->toBe('HA672242')
        ->and($parsed->getBirthDate()->value())->toBe('580225')->and($parsed->getExpiryDate()->value())->toBe('960108')
        ->and($parsed->getNationality())->toBe('YTO')->and($parsed->getOptionalData())->toBe(str_repeat('<', 14));
    $second = Td3::parse(TestData::UPPER, TestData::lower(number: 'AB2134<<<', birth: '520727'));
    expect($second->getDocumentNumber())->toBe('AB2134')->and($second->getBirthDate()->value())->toBe('520727');
});

it('parses the fictional ICAO Part 4 TD3 specimen without losing any source field', function (): void {
    // P4 Appendix B Figure B-1, using the fictitious issuing state Utopia.
    foreach ([new Td3(TestData::UPPER, TestData::LOWER), Td3::parse(TestData::UPPER, TestData::LOWER), Td3::tryParse(TestData::UPPER, TestData::LOWER)] as $mrz) {
        expect($mrz)->toBeInstanceOf(Td3::class)->and($mrz->rawLines())->toBe([TestData::UPPER, TestData::LOWER])
            ->and($mrz->getDocumentCode())->toBe('PP')->and($mrz->getIssuingAuthority())->toBe('UTO')
            ->and($mrz->getNameField())->toBe('ERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<')
            ->and($mrz->getDocumentNumberField())->toBe('L898902C3')->and($mrz->getDocumentNumber())->toBe('L898902C3')
            ->and($mrz->getNationality())->toBe('UTO')->and($mrz->getSex())->toBe('F')
            ->and($mrz->getOptionalData())->toBe('ZE184226B<<<<<')
            ->and($mrz->getBirthDate()->value())->toBe('740812')->and($mrz->getBirthDate()->precision())->toBe(DatePrecision::Complete)
            ->and($mrz->getExpiryDate()->value())->toBe('340415')->and($mrz->getExpiryDate()->precision())->toBe(DatePrecision::Complete);
    }
    expect(Td3::check(TestData::UPPER, TestData::LOWER))->toBeNull()->and(Td3::isValid(TestData::UPPER, TestData::LOWER))->toBeTrue();
});

it('checks all document and optional field positions against independently weighted alphabet values', function (): void {
    foreach (['0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ<'] as $alphabet) {
        foreach (str_split($alphabet) as $character) {
            for ($position = 0; $position < 9; $position++) {
                $number = substr_replace('000000000', $character, $position, 1);
                $lower = TestData::lower(number: $number);
                expect(Td3::parse(TestData::UPPER, $lower)->rawLines())->toBe([TestData::UPPER, $lower]);
            }
            for ($position = 0; $position < 14; $position++) {
                $optional = substr_replace(str_repeat('<', 14), $character, $position, 1);
                $lower = TestData::lower(optional: $optional);
                expect(Td3::parse(TestData::UPPER, $lower)->getOptionalData())->toBe($optional);
            }
        }
    }
});

it('checks each of the five control positions independently with field specific safe reasons', function (): void {
    foreach ([
        [9, InvalidTd3Reason::InvalidDocumentNumberCheckDigit],
        [19, InvalidTd3Reason::InvalidBirthDateCheckDigit],
        [27, InvalidTd3Reason::InvalidExpiryDateCheckDigit],
        [42, InvalidTd3Reason::InvalidOptionalDataCheckDigit],
        [43, InvalidTd3Reason::InvalidCompositeCheckDigit],
    ] as [$position, $reason]) {
        expect($reason)->toBeInstanceOf(InvalidReason::class);
        foreach (str_split('0123456789') as $replacement) {
            if ($replacement === TestData::LOWER[$position]) {
                continue;
            }
            $lower = substr_replace(TestData::LOWER, $replacement, $position, 1);
            // Recompute outer control to isolate the inner rule, rather than
            // obtaining a rejection from some other checksum accidentally.
            if ($position !== 43) {
                $lower = TestData::repairComposite($lower);
            }
            expect(Td3::check(TestData::UPPER, $lower))->toBe($reason)
                ->and(Td3::tryParse(TestData::UPPER, $lower))->toBeNull()->and(Td3::isValid(TestData::UPPER, $lower))->toBeFalse();
            foreach (['__construct', 'parse'] as $method) {
                try {
                    $method === '__construct' ? new Td3(TestData::UPPER, $lower) : Td3::parse(TestData::UPPER, $lower);
                    test()->fail('A false TD3 control must be rejected.');
                } catch (InvalidTd3Exception $exception) {
                    expect($exception)->toBeInstanceOf(DomainException::class)->and($exception->reason)->toBe($reason)
                        ->and($exception->getPrevious())->toBeNull()->and($exception->getMessage())->not->toBeEmpty();
                }
            }
        }
    }
});

it('requires numeric controls including zero without confusing filler with a digit', function (): void {
    foreach ([9, 19, 27, 43] as $position) {
        foreach (['<', 'A', 'Z'] as $replacement) {
            expect(Td3::check(TestData::UPPER, substr_replace(TestData::LOWER, $replacement, $position, 1)))->not->toBeNull();
        }
    }
    // P4 has no TD3 long-number escape rule. A filler at position10 is not
    // permission to append optional data to the nine-character number field.
    $overflow = TestData::repairComposite(substr_replace(TestData::LOWER, '<', 9, 1));
    expect(Td3::check(TestData::UPPER, $overflow))->toBe(InvalidTd3Reason::InvalidDocumentNumberCheckDigit);
});

it('applies composite weights continuously and excludes nationality and sex', function (): void {
    foreach (['D<<', 'XXA', 'XXB', 'XXX', 'UNA'] as $nationality) {
        foreach (['M', 'F', '<'] as $sex) {
            $lower = substr_replace(substr_replace(TestData::LOWER, $nationality, 10, 3), $sex, 20, 1);
            expect(TestData::composite($lower))->toBe(TestData::LOWER[43])
                ->and(Td3::parse(TestData::UPPER, $lower)->getNationality())->toBe($nationality)
                ->and(Td3::parse(TestData::UPPER, $lower)->getSex())->toBe($sex);
        }
    }
    foreach ([
        TestData::lower(number: '000000000'), TestData::lower(birth: '000229'),
        TestData::lower(expiry: '391231'), TestData::lower(optional: 'A0000000000000'),
    ] as $repairedInner) {
        expect($repairedInner[43])->not->toBe(TestData::LOWER[43]);
        $brokenOuter = substr_replace($repairedInner, TestData::LOWER[43], 43, 1);
        expect(Td3::check(TestData::UPPER, $brokenOuter))->toBe(InvalidTd3Reason::InvalidCompositeCheckDigit);
    }
});

it('accepts both official absent optional data controls and rejects filler for present data', function (): void {
    foreach (['0', '<'] as $control) {
        $lower = TestData::lower(optional: str_repeat('<', 14), optionalDigit: $control);
        expect(Td3::parse(TestData::UPPER, $lower)->getOptionalData())->toBe(str_repeat('<', 14));
    }
    foreach (['1', '9', 'A'] as $control) {
        $lower = TestData::lower(optional: str_repeat('<', 14), optionalDigit: $control);
        expect(Td3::check(TestData::UPPER, $lower))->toBe(InvalidTd3Reason::InvalidOptionalDataCheckDigit);
    }
    foreach (['A<<<<<<<<<<<<<', '<<<<<<<<<<<<<A', '00000000000000'] as $optional) {
        expect(Td3::check(TestData::UPPER, TestData::lower(optional: $optional, optionalDigit: '<')))
            ->toBe(InvalidTd3Reason::InvalidOptionalDataCheckDigit);
    }
});

it('preserves significant leading zeroes internal fillers and the entire name field', function (): void {
    foreach (['000000001' => '000000001', 'A<0000<<<' => 'A<0000', '00A<<<<<<' => '00A', '<<<<<<<<<' => ''] as $field => $number) {
        $mrz = Td3::parse(TestData::UPPER, TestData::lower(number: (string) $field));
        expect($mrz->getDocumentNumberField())->toBe((string) $field)->and($mrz->getDocumentNumber())->toBe($number);
    }
    // P4 §4.2.3: a primary-only name, a fully occupied primary name and
    // a name reaching position44 must all remain source data, not guessed
    // original personal names or an asserted truncation history.
    foreach ([str_pad('ARKFREITH', 39, '<'), str_repeat('A', 39), 'PAPANDROPOULOUS<<JONATHON<WARREN<TREVOR'] as $name) {
        $upper = 'PPUTO'.$name;
        expect(Td3::parse($upper, TestData::LOWER)->getNameField())->toBe($name);
    }
});

it('preserves historical passport codes without applying future issuance rules to existing documents', function (): void {
    // P4 §4.4 harmonization dates concern issuance (2026/2028) and
    // retirement (2038). An MRZ has no issue date or unambiguous century.
    foreach (array_merge(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), ['<']) as $secondary) {
        $upper = 'P'.$secondary.substr(TestData::UPPER, 2);
        $mrz = Td3::parse($upper, TestData::LOWER);
        expect($mrz->getDocumentCode())->toBe('P'.$secondary)
            ->and($mrz->hasHarmonizedDocumentCode())->toBe(in_array('P'.$secondary, ['PP', 'PE', 'PD', 'PO', 'PR', 'PT', 'PS', 'PL', 'PM'], true));
    }
    foreach (['PP', 'PE', 'PD', 'PO', 'PR', 'PT', 'PS', 'PL', 'PM'] as $code) {
        $mrz = Td3::parse($code.substr(TestData::UPPER, 2), TestData::LOWER);
        expect($mrz->getDocumentCode())->toBe($code)->and($mrz->hasHarmonizedDocumentCode())->toBeTrue();
    }
    foreach (['371231', '380101', '991231', '000101'] as $expiry) {
        expect(Td3::parse('P<'.substr(TestData::UPPER, 2), TestData::lower(expiry: $expiry))->getExpiryDate()->value())->toBe($expiry);
    }
});

it('rejects wrong field alphabets with controls independently repaired', function (): void {
    foreach ([
        [substr_replace(TestData::UPPER, 'V', 0, 1), TestData::LOWER, InvalidTd3Reason::InvalidDocumentCode],
        [substr_replace(TestData::UPPER, '0', 1, 1), TestData::LOWER, InvalidTd3Reason::InvalidDocumentCode],
        [substr_replace(TestData::UPPER, '0', 2, 1), TestData::LOWER, InvalidTd3Reason::InvalidIssuingAuthority],
        [substr_replace(TestData::UPPER, '0', 3, 1), TestData::LOWER, InvalidTd3Reason::InvalidIssuingAuthority],
        [substr_replace(TestData::UPPER, '0', 4, 1), TestData::LOWER, InvalidTd3Reason::InvalidIssuingAuthority],
        [substr_replace(TestData::UPPER, '9', 5, 1), TestData::LOWER, InvalidTd3Reason::InvalidName],
        [TestData::UPPER, TestData::lower(nationality: 'UT0'), InvalidTd3Reason::InvalidNationality],
        [TestData::UPPER, TestData::lower(sex: 'X'), InvalidTd3Reason::InvalidSex],
        [TestData::UPPER, TestData::lower(sex: '0'), InvalidTd3Reason::InvalidSex],
    ] as [$upper, $lower, $reason]) {
        expect(Td3::check($upper, $lower))->toBe($reason);
    }
    foreach (['D<<', 'UTO', 'XYZ', 'UNA'] as $issuer) {
        expect(Td3::parse(substr_replace(TestData::UPPER, $issuer, 2, 3), TestData::LOWER)->getIssuingAuthority())->toBe($issuer);
    }
});

it('requires two exact 44 byte lines and never silently normalizes input', function (): void {
    foreach ([
        ['', TestData::LOWER], [TestData::UPPER, ''],
        [substr(TestData::UPPER, 1), TestData::LOWER], [TestData::UPPER.'<', TestData::LOWER],
        [TestData::UPPER, substr(TestData::LOWER, 1)], [TestData::UPPER, TestData::LOWER.'<'],
        [TestData::UPPER."\n", TestData::LOWER], [TestData::UPPER, TestData::LOWER."\r\n"],
        [TestData::UPPER."\n".TestData::LOWER, ''], [str_repeat('<', 4096), TestData::LOWER],
    ] as [$upper, $lower]) {
        expect(Td3::check($upper, $lower))->toBe(InvalidTd3Reason::InvalidLength)
            ->and(Td3::tryParse($upper, $lower))->toBeNull()->and(Td3::isValid($upper, $lower))->toBeFalse();
    }
    foreach (["\0", "\t", "\n", "\r", ' ', 'a', '>', '?', "\x80", "\xff"] as $bad) {
        expect(Td3::check(substr_replace(TestData::UPPER, $bad, 25, 1), TestData::LOWER))->toBe(InvalidTd3Reason::InvalidCharacter)
            ->and(Td3::check(TestData::UPPER, substr_replace(TestData::LOWER, $bad, 0, 1)))->toBe(InvalidTd3Reason::InvalidCharacter);
    }
    foreach (['Ａ', 'é', '−', "\u{00A0}"] as $unicode) {
        $upper = substr_replace(TestData::UPPER, $unicode, 5, strlen($unicode));
        expect(strlen($upper))->toBe(44)->and(Td3::check($upper, TestData::LOWER))->toBe(InvalidTd3Reason::InvalidCharacter);
    }
});

it('keeps date lexical possibility separate from century document age and expiry', function (): void {
    foreach (['000229', '040229', '960229', '991231', '000101', '010101', '260101', '370101', '380101'] as $date) {
        $lower = TestData::lower(birth: $date, expiry: $date);
        $mrz = Td3::parse(TestData::UPPER, $lower);
        expect($mrz->getBirthDate()->value())->toBe($date)->and($mrz->getBirthDate()->precision())->toBe(DatePrecision::Complete)
            ->and($mrz->getExpiryDate()->value())->toBe($date)->and($mrz->getExpiryDate()->precision())->toBe(DatePrecision::Complete);
    }
    foreach (['010229', '230229', '000230', '000431', '001131', '000000', '001301', '000132', '000100', '009999'] as $date) {
        expect(Td3::check(TestData::UPPER, TestData::lower(birth: $date)))->toBe(InvalidTd3Reason::InvalidBirthDate)
            ->and(Td3::check(TestData::UPPER, TestData::lower(expiry: $date)))->toBe(InvalidTd3Reason::InvalidExpiryDate);
    }
});

it('retains unknown and partial birth dates including unknown individual digits', function (): void {
    foreach (['<<<<<<' => DatePrecision::Unknown, '74<<<<' => DatePrecision::Partial, '<<0812' => DatePrecision::Partial,
        '7<0812' => DatePrecision::Partial, '740<12' => DatePrecision::Partial, '74081<' => DatePrecision::Partial,
        '74<812' => DatePrecision::Partial, '<00229' => DatePrecision::Partial, '0<0229' => DatePrecision::Partial,
        '<<0<31' => DatePrecision::Partial, '<<0229' => DatePrecision::Partial] as $date => $precision) {
        $mrz = Td3::parse(TestData::UPPER, TestData::lower(birth: $date));
        expect($mrz->getBirthDate()->value())->toBe($date)->and($mrz->getBirthDate()->precision())->toBe($precision);
    }
    foreach (['<<0230', '<<0431', '<10229', '<<00<<', '<<13<<', '<<<<00', '<<<<32', '7A0812'] as $date) {
        expect(Td3::check(TestData::UPPER, TestData::lower(birth: $date)))->toBe(InvalidTd3Reason::InvalidBirthDate);
    }
    // P3 §4.8's unknown-date permission names birth specifically, not expiry.
    foreach (['<<<<<<', '34<<<<', '<<0415', '34041<', '340A15'] as $date) {
        expect(Td3::check(TestData::UPPER, TestData::lower(expiry: $date)))->toBe(InvalidTd3Reason::InvalidExpiryDate);
    }
});

it('does not introduce a registered identifier or a new generic integration contract', function (): void {
    expect((new ReflectionClass(Td3::class))->isFinal())->toBeTrue()
        ->and((new ReflectionClass(Td3::class))->isReadOnly())->toBeTrue()
        ->and(is_subclass_of(Td3::class, \Stdnum\Contract\Validator::class))->toBeFalse();
    foreach (Registry::all() as $type) {
        expect($type['class'])->not->toBe(Td3::class);
    }
});

it('validates directly constructed MRZ date representations without making a century choice', function (): void {
    foreach (['000229', '040229', '960229', '991231', '000101'] as $raw) {
        $date = new MrzDate($raw);
        expect($date->value())->toBe($raw)->and($date->precision())->toBe(DatePrecision::Complete);
    }
    foreach (['74<<<<', '<<0812', '7<0812', '740<12', '74081<', '74<812', '<00229', '0<0229', '<<0<31', '<<0229'] as $raw) {
        $date = new MrzDate($raw);
        expect($date->value())->toBe($raw)->and($date->precision())->toBe(DatePrecision::Partial);
    }
    $date = new MrzDate('<<<<<<');
    expect($date->value())->toBe('<<<<<<')->and($date->precision())->toBe(DatePrecision::Unknown)
        ->and((new ReflectionClass(MrzDate::class))->isFinal())->toBeTrue()
        ->and((new ReflectionClass(MrzDate::class))->isReadOnly())->toBeTrue();
    foreach (['', '74081', '7408120', '010229', '000230', '000431', '001131', '000000', '001301', '000132', '000100', '009999', '<<0230', '<<0431', '<10229', '<<00<<', '<<13<<', '<<<<00', '<<<<32', '7A0812', "74081\n", "7408\x801", '７４０８１２'] as $raw) {
        try {
            new MrzDate($raw);
            test()->fail('A lexically impossible MRZ date must be rejected.');
        } catch (InvalidArgumentException $exception) {
            expect($exception->getMessage())->not->toBeEmpty()
                ->and($exception->getMessage())->not->toContain($raw === '' ? 'empty-input-marker' : $raw)
                ->and($exception->getPrevious())->toBeNull();
        }
    }
});
