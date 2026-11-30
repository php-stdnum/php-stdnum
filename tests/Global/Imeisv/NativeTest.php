<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Imei;
use Stdnum\Global\Imeisv;
use Stdnum\Global\ImeisvFormat;
use Stdnum\Global\InvalidImeisvException;

beforeEach(function (): void {
    expect(class_exists(Imeisv::class))->toBeTrue();
});

function imeisvNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['official_examples'])->toHaveCount(1)
        ->and($fixture['boundaries'])->toHaveCount(600)->and($fixture['positional'])->toHaveCount(144);

    return $fixture;
}

it('reconstructs the authoritative RFC IMEISV example from its named TAC SNR and SVN fields', function (): void {
    expect(class_exists(Imeisv::class))->toBeTrue();
    $source = imeisvNativeFixture()['official_examples'][0];
    expect($source['source_urn'])->toBe('urn:gsma:imei:90420156-025763-0;svn=42')
        ->and($source['imeisv'])->toBe('9042015602576342');
    $number = Imeisv::parse($source['imeisv']);
    expect($number->getTypeAllocationCode())->toBe('90420156')->and($number->getSerialNumber())->toBe('025763')
        ->and($number->getSoftwareVersionNumber())->toBe('42')->and($number->isSoftwareVersionReserved())->toBeFalse();
});

it('preserves every IMEISV field including zeros and exposes reserved SVN99 structurally', function (): void {
    foreach (imeisvNativeFixture()['boundaries'] as $row) {
        $raw = $row['imeisv'];
        $number = new Imeisv($raw);
        expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and(json_encode($number))->toBe('"'.$raw.'"')
            ->and($number->jsonSerialize())->toBe($raw)->and($number->format())->toBe($raw)
            ->and($number->format(ImeisvFormat::Raw))->toBe($raw)->and($number->format(ImeisvFormat::Masked))->toBe(str_repeat('*', 16))
            ->and($number->getTypeAllocationCode())->toBe($row['tac'])->and($number->getSerialNumber())->toBe($row['snr'])
            ->and($number->getSoftwareVersionNumber())->toBe($row['svn'])->and($number->isSoftwareVersionReserved())->toBe($row['reserved'])
            ->and(Imeisv::tryParse($raw)?->compact())->toBe($raw)->and(Imeisv::isValid($raw))->toBeTrue()
            ->and(Imeisv::check($raw))->toBeNull()->and($number->toImei())->toBeInstanceOf(Imei::class)
            ->and($number->toImei()->compact())->toBe($row['imei'])->and($number->toImei()->toImeisv($row['svn'])->compact())->toBe($raw);
    }
    expect(Imeisv::corroboration())->toBe([]);
    $reflection = new ReflectionClass(Imeisv::class);
    expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue();
});

it('accepts independent decimal substitutions at every IMEISV position without an invented checksum', function (): void {
    foreach (imeisvNativeFixture()['positional'] as $raw) {
        expect(preg_match('/\A[0-9]{16}\z/D', $raw))->toBe(1)->and(Imeisv::parse($raw)->compact())->toBe($raw)
            ->and(Imeisv::check($raw))->toBeNull();
    }
    foreach (['00', '98', '99'] as $svn) {
        expect(Imeisv::parse('26053179311383'.$svn)->getSoftwareVersionNumber())->toBe($svn)
            ->and(Imeisv::parse('26053179311383'.$svn)->isSoftwareVersionReserved())->toBe($svn === '99');
    }
});

it('trims only six outer IMEISV ASCII whitespace bytes and rejects all wrappers', function (): void {
    $raw = '9042015602576342';
    foreach ([" ", "\t", "\n", "\r", "\v", "\f", " \t\n\r\v\f"] as $padding) {
        expect(Imeisv::parse($padding.$raw.$padding)->compact())->toBe($raw);
    }
    foreach (["\0", "\u{00A0}", "\u{2003}", "\u{200B}", "\u{FEFF}"] as $padding) {
        expect(Imeisv::check($padding.$raw.$padding))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['90420156-025763-42', '90420156 025763 42', 'IMEISV:9042015602576342', 'urn:gsma:imei:90420156-025763-0;svn=42', 'urn:gsma:imeisv:9042015602576342', '９０４２０１５６０２５７６３４２', '٩٠٤٢٠١٥٦٠٢٥٧٦٣٤٢', '904201560257634X', "9042015602576342\0"] as $value) {
        expect(Imeisv::check($value))->toBe(GenericInvalidReason::InvalidFormat)->and(Imeisv::tryParse($value))->toBeNull()
            ->and(Imeisv::isValid($value))->toBeFalse();
    }
    foreach (['0', '90420156025763', '904201560257630', '90420156025763420'] as $value) {
        expect(Imeisv::check($value))->toBe(GenericInvalidReason::InvalidLength);
    }
});

it('rejects invalid IMEISV characters at all sixteen positions with safe typed errors', function (): void {
    for ($position = 0; $position < 16; $position++) {
        $raw = substr_replace('9042015602576342', 'X', $position, 1);
        try {
            Imeisv::parse($raw);
            test()->fail('Invalid IMEISV must throw.');
        } catch (InvalidImeisvException $error) {
            expect($error->reason)->toBe(GenericInvalidReason::InvalidFormat)->and($error->value)->toBe($raw)
                ->and($error->getMessage())->not->toContain($raw);
        }
    }
});

it('applies no IMEISV checksum or allocation rejection to any two digit decimal software version', function (): void {
    foreach (imeisvNativeFixture()['boundaries'] as $row) {
        expect(Imeisv::check($row['imeisv']))->toBeNull();
    }
});
