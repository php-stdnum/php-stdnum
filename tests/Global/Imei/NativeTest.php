<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Imei;
use Stdnum\Global\ImeiFormat;
use Stdnum\Global\Imeisv;
use Stdnum\Global\InvalidImeiException;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

beforeEach(function (): void {
    expect(class_exists(Imei::class))->toBeTrue();
});

function imeiNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['official_examples'])->toHaveCount(1)
        ->and($fixture['controls'])->toHaveCount(10)->and($fixture['positional'])->toHaveCount(126)
        ->and($fixture['boundaries'])->toHaveCount(10);

    return $fixture;
}

function imeiFullCodeRemainder(#[SensitiveParameter] string $raw): int
{
    // A decimal substitution table over the whole checked code, independent of body-complement generation.
    $doubled = '0246813579';
    $sum = 0;
    foreach (str_split($raw) as $index => $digit) {
        $sum += (int) ($index % 2 === 1 ? $doubled[(int) $digit] : $digit);
    }

    return $sum % 10;
}

it('matches the normative IMEI Annex B worked vector and its independent sum', function (): void {
    expect(class_exists(Imei::class))->toBeTrue();
    $source = imeiNativeFixture()['official_examples'][0];
    expect($source['body'])->toBe('26053179311383')->and($source['sum'])->toBe(53)
        ->and($source['imei'])->toBe('260531793113837')->and(imeiFullCodeRemainder($source['imei']))->toBe(0);
    $number = Imei::parse($source['imei']);
    expect($number->getTypeAllocationCode())->toBe('26053179')->and($number->getSerialNumber())->toBe('311383')
        ->and($number->getCheckDigit())->toBe('7');
});

it('preserves IMEI leading zeros fixed identity and fully masked presentation', function (): void {
    foreach (imeiNativeFixture()['boundaries'] as $raw) {
        $number = new Imei($raw);
        expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and(json_encode($number))->toBe('"'.$raw.'"')
            ->and($number->jsonSerialize())->toBe($raw)->and($number->format())->toBe($raw)
            ->and($number->format(ImeiFormat::Raw))->toBe($raw)->and($number->format(ImeiFormat::Masked))->toBe(str_repeat('*', 15))
            ->and($number->getTypeAllocationCode())->toBe(substr($raw, 0, 8))->and($number->getSerialNumber())->toBe(substr($raw, 8, 6))
            ->and($number->getCheckDigit())->toBe($raw[14])->and(Imei::tryParse($raw)?->compact())->toBe($raw)
            ->and(Imei::isValid($raw))->toBeTrue()->and(Imei::check($raw))->toBeNull()->and(imeiFullCodeRemainder($raw))->toBe(0);
        expect((new ReflectionClass($number))->isFinal())->toBeTrue()->and((new ReflectionClass($number))->isReadOnly())->toBeTrue();
    }
    expect(Imei::corroboration())->toBe([Corroboration::Checksum]);
});

it('accepts every IMEI check digit and each body position using independent vectors', function (): void {
    $fixture = imeiNativeFixture();
    expect(implode('', array_column($fixture['controls'], 'control')))->toBe('0123456789');
    foreach (array_merge(array_column($fixture['controls'], 'imei'), array_column($fixture['positional'], 'imei')) as $raw) {
        expect(imeiFullCodeRemainder($raw))->toBe(0)->and(Imei::parse($raw)->compact())->toBe($raw);
    }
});

it('rejects every IMEI single decimal substitution at all fifteen positions', function (): void {
    foreach (array_column(imeiNativeFixture()['controls'], 'imei') as $raw) {
        for ($position = 0; $position < 15; $position++) {
            for ($digit = 0; $digit < 10; $digit++) {
                if ($raw[$position] === (string) $digit) {
                    continue;
                }
                $mutant = substr_replace($raw, (string) $digit, $position, 1);
                expect(imeiFullCodeRemainder($mutant))->not->toBe(0)
                    ->and(Imei::check($mutant))->toBe(GenericInvalidReason::InvalidChecksum)
                    ->and(Imei::tryParse($mutant))->toBeNull()->and(Imei::isValid($mutant))->toBeFalse();
            }
        }
    }
});

it('trims only the six outer IMEI ASCII whitespace characters', function (): void {
    $raw = '260531793113837';
    foreach ([" ", "\t", "\n", "\r", "\v", "\f", " \t\n\r\v\f"] as $padding) {
        expect(Imei::parse($padding.$raw.$padding)->compact())->toBe($raw);
    }
    foreach (["\0", "\u{00A0}", "\u{2003}", "\u{200B}", "\u{FEFF}"] as $padding) {
        expect(Imei::check($padding.$raw.$padding))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('keeps checked IMEI separate from bare base grouped URN and network spare representations', function (): void {
    $fixture = imeiNativeFixture();
    foreach (['26053179311383', '2605317931138370', str_repeat('1', 1), str_repeat('1', 13), str_repeat('1', 16), str_repeat('1', 17)] as $raw) {
        expect(Imei::check($raw))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['26053179-311383-7', '26-053179-311383-7', '26053179 311383 7', 'IMEI:260531793113837', $fixture['rfc']['urn'], 'urn:gsma:imei:90420156-025763-0;svn=42', '２６０５３１７９３１１３８３７', '٢٦٠٥٣١٧٩٣١١٣٨٣٧', "260531793113837\0", '26053179311383X', '26053179311383+'] as $raw) {
        expect(Imei::check($raw))->toBe(GenericInvalidReason::InvalidFormat)->and(Imei::tryParse($raw))->toBeNull();
    }
    expect(Imei::check('260531793113830'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($fixture['rfc']['network'])->toBe('904201560257630')->and(Imei::check($fixture['rfc']['network']))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(Imei::parse($fixture['rfc']['checked'])->compact())->toBe($fixture['rfc']['checked']);
    // A zero check digit is valid checked data; a bare decimal string cannot reveal its transport origin.
    expect(Imei::parse('000000000000000')->getCheckDigit())->toBe('0');
});

it('converts IMEI to explicit software versions without changing TAC or SNR', function (): void {
    foreach (imeiNativeFixture()['boundaries'] as $raw) {
        $number = Imei::parse($raw);
        for ($svn = 0; $svn < 100; $svn++) {
            $software = str_pad((string) $svn, 2, '0', STR_PAD_LEFT);
            $converted = $number->toImeisv($software);
            expect($converted)->toBeInstanceOf(Imeisv::class)->and($converted->compact())->toBe(substr($raw, 0, 14).$software)
                ->and($converted->getSoftwareVersionNumber())->toBe($software)->and($converted->isSoftwareVersionReserved())->toBe($svn === 99)
                ->and($converted->toImei()->compact())->toBe($raw);
        }
    }
});

it('rejects malformed IMEI software conversion arguments with value independent errors', function (): void {
    $number = Imei::parse('260531793113837');
    foreach (['', '0', '000', ' 00', '00 ', '9X', '９９', '٩٩', "\0\0", 'private-device-software-426713'] as $argument) {
        try {
            $number->toImeisv($argument);
            test()->fail('Malformed software version must throw.');
        } catch (InvalidArgumentException $error) {
            expect($error->getMessage())->not->toContain($argument === '' ? 'private-never-present' : $argument);
        }
    }
    $parameter = (new ReflectionMethod(Imei::class, 'toImeisv'))->getParameters()[0];
    expect($parameter->isOptional())->toBeFalse()->and((string) $parameter->getType())->toBe('string')
        ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
});

it('retains bounded IMEI original input typed reasons and safe diagnostics', function (): void {
    foreach (['260531793113830' => GenericInvalidReason::InvalidChecksum, '00000000000000' => GenericInvalidReason::InvalidLength, 'private-device-imei-426713' => GenericInvalidReason::InvalidFormat] as $raw => $reason) {
        $raw = (string) $raw;
        try {
            Imei::parse($raw);
            test()->fail('Invalid IMEI must throw.');
        } catch (InvalidImeiException $error) {
            expect($error->reason)->toBe($reason)->and($error->value)->toBe($raw)->and($error->getMessage())->not->toContain($raw);
        }
    }
    $raw = str_repeat('8', 4097);
    expect(Imei::check($raw))->toBe(InputRejection::TooLarge);
    try {
        new Imei($raw);
        test()->fail('Oversized IMEI must throw.');
    } catch (InvalidImeiException $error) {
        expect($error->reason)->toBe(InputRejection::TooLarge)
            ->and($error->value)->toBe(Redact::label($raw))->and(strlen($error->value))->toBeLessThan(4097)->and($error->getMessage())->not->toContain(substr($raw, 0, 40));
    }
});
