<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\SepaCreditorIdentifier;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the SDD scheme control independently of the creditor business code', function (): void {
    expect(class_exists(SepaCreditorIdentifier::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-sepa-creditor-identifier.json');
    expect($rows)->toHaveCount(221);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(SepaCreditorIdentifier::check($row['input']))->toBe($reason)
            ->and(SepaCreditorIdentifier::isValid($row['input']))->toBe($row['valid']);
    }
    // Each of the three German business positions is restricted, including
    // the two adjacent to the check pair and the national number.
    foreach (['?0X', 'X?0', 'X0?'] as $business) {
        expect(SepaCreditorIdentifier::check('DE98'.$business.'09999999999'))->toBe(GenericInvalidReason::InvalidComponent);
    }
    expect(SepaCreditorIdentifier::corroboration())->toBe([Corroboration::Checksum]);
});

it('admits the listed communities without a national layout and no other country code', function (): void {
    // ISO codes of the places in EPC409-09 v8 §5 that have no layout in the next test.
    // The EPC lists Åland under FI. The library also admits its own code, AX.
    $listed = [
        'AD', 'AL', 'AX', 'BG', 'BL', 'FI', 'GF', 'GG', 'GI', 'GP', 'IM', 'IS', 'JE',
        'MD', 'ME', 'MF', 'MK', 'MQ', 'PL', 'PM', 'RE', 'RO', 'RS', 'VA', 'YT',
    ];
    $admitted = [];
    foreach (range('A', 'Z') as $first) {
        foreach (range('A', 'Z') as $second) {
            // 00 is never a check pair, so an admitted country and field always end at the checksum.
            if (SepaCreditorIdentifier::check($first.$second.'00ZZZ7A') === GenericInvalidReason::InvalidChecksum) {
                $admitted[] = $first.$second;
            }
        }
    }
    expect($admitted)->toBe($listed);
});

it('applies each supported national layout up to its limits', function (): void {
    // EPC262-08 §8 describes the first accepted sample of each country. The library also takes any letters and
    // digits of the right length for ES, FR, LV and MC, and any final letter for MT. Their last sample covers that.
    $eleven = [['12345678901'], ['1234567890', '123456789012', '1234567890A']];
    $six = [['123456'], ['12345', '1234567', '12345A']];
    $french = [['01AF23', '01AZ23'], ['01AF2', '01AF234', '01AF-3']];
    $sixteen = [['A1B2C3D4E5F6G7H8'], ['A1B2C3D4E5F6G7H', 'A1B2C3D4E5F6G7H8I', 'A1B2C3D4E5F6G7-8']];
    // Accepted fields, then refused fields one step outside a width, a fixed character or a character class.
    $layouts = [
        'AT' => [['01234567890'], ['11234567890', '0123456789', '012345678901', '0123456789A']],
        'BE' => [['1234567890', '123D1', '123D123456789'], ['123456789', '12345678901', '123456789A', '123D', '123D1234567890', '12D1', '1234D1', '12AD1', '123DA', '123E1']],
        'CH' => $eleven,
        'CY' => [['0A1Z'], ['0A1', '0A1Z2', '0A-Z']],
        'CZ' => [['12345'], ['02345', '1234', '123456', '1234A']],
        'DE' => $eleven,
        'DK' => [['AB1Z01234567'], ['AB1Z0123456', 'AB1Z012345678', 'AB1Z0123456A', 'AB-Z01234567']],
        'EE' => [['EE12345678901', 'LV12345678901'], ['E112345678901', 'E12345678901', 'EEE12345678901', 'EE1234567890', 'EE123456789012', 'EE1234567890A']],
        'ES' => [['X0000000T', '00000000T', '123456789'], ['X0000000', 'X0000000T1', 'X000000-T']],
        'FR' => $french,
        'GB' => [['SDDAB1Z123456', 'SDDAB1Z1234560123456789ABCDE'], ['SDDAB1Z12345', 'SDDAB1123456', 'SDDAB1ZX123456', 'SDXAB1Z123456', 'SDDAB-Z123456', 'SDDAB1Z12345A', 'SDDAB1Z123456-']],
        'GR' => [['12345'], ['1234', '123456', '1234A']],
        'HR' => $eleven,
        'HU' => [['A12345678', 'E12345678'], ['B12345678', 'A1234567', 'A123456789', 'A1234567A']],
        'IE' => $six,
        'IT' => $sixteen,
        'LI' => $eleven,
        'LT' => [['123456789', 'P12345678'], ['Q12345678', '12345678', '1234567890', '1P2345678']],
        'LU' => [['0ABCDEFGHI123456789'], ['1ABCDEFGHI123456789', '0ABCDEFGHI12345678', '0ABCDEFGHI1234567890', '0ABCDEFGHI12345678-']],
        'LV' => [['42000000009', '0123456789A'], ['4200000000', '420000000091', '4200000000-']],
        'MC' => $french,
        'MT' => [['123456789T', '123456789Z'], ['12345678T', '1234567890', '1234567890T', '12345678AT']],
        'NL' => [['123456789012'], ['12345678901', '1234567890123', '12345678901A']],
        'NO' => [['123456789'], ['12345678', '1234567890', '12345678A']],
        'PT' => $six,
        'SE' => [['1234567890'], ['123456789', '12345678901', '123456789012', '123456789A']],
        'SI' => [['12345678'], ['1234567', '123456789', '1234567A']],
        'SK' => [['71234567890'], ['61234567890', '7123456789', '712345678901', '7123456789A']],
        'SM' => $sixteen,
    ];
    foreach ($layouts as $country => [$accepted, $refused]) {
        foreach ($accepted as $national) {
            expect(SepaCreditorIdentifier::check($country.'00ZZZ'.$national))->toBe(GenericInvalidReason::InvalidChecksum, $country.' '.$national);
        }
        foreach ($refused as $national) {
            expect(SepaCreditorIdentifier::check($country.'00ZZZ'.$national))->toBe(GenericInvalidReason::InvalidComponent, $country.' '.$national);
        }
    }
});

it('refuses punctuation in a business code only where the issuer forbids it', function (): void {
    // The Bundesbank forbids special characters. EPC262-08 §§8.1.14 and 8.1.15 call the code
    // alphanumeric without a rule for refusing others.
    expect(SepaCreditorIdentifier::check('DE98A?109999999999'))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(SepaCreditorIdentifier::check('LU13A?10000000000000000000'))->toBeNull()
        ->and(SepaCreditorIdentifier::check('MT23A?1000000123M'))->toBeNull();
});

it('retains the complete creditor identifier and protects implicit disclosures', function (): void {
    expect(class_exists(SepaCreditorIdentifier::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(SepaCreditorIdentifier::class, 'DE98X0Y09999999999', 'de98 x0y 09999999999', 'DE97X0Y09999999999', GenericInvalidReason::InvalidChecksum)))->toBeNull();
});

it('varies only business designations of the Bundesbank test creditor', function (): void {
    expect(class_exists(SepaCreditorIdentifier::class))->toBeTrue();
    foreach ([0 => '266', 1 => '627', 42 => '601', -1 => '896'] as $seed => $code) {
        expect(Outcome::of(fn () => SepaCreditorIdentifier::fake(seed: $seed)->value()))->toBe('DE98'.$code.'09999999999');
    }
});
