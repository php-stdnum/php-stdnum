<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidIsrcException;
use Stdnum\Global\Isrc;
use Stdnum\Global\IsrcFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function isrcNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['agency_list_version'])->toBe('2026-10')
        ->and($fixture['source_rows'])->toBe(229)->and($fixture['agency_codes'])->toHaveCount(228)
        ->and($fixture['illustrations'])->toHaveCount(2)->and($fixture['nonallocatable_prefixes'])->toBe(['USS1Z', 'JMK40'])
        ->and($fixture['tc_forbidden_minimum_year'])->toBe('26');

    return $fixture;
}

it('retains an immutable checksum-free recording code with exact native presentations', function (): void {
    $number = new Isrc('USAAA2000000');
    expect($number->value)->toBe('USAAA2000000')->and($number->value())->toBe('USAAA2000000')
        ->and($number->compact())->toBe('USAAA2000000')->and((string) $number)->toBe('USAAA2000000')
        ->and($number->jsonSerialize())->toBe('USAAA2000000')->and(json_encode($number))->toBe('"USAAA2000000"')
        ->and($number->format())->toBe('USAAA2000000')->and($number->format(IsrcFormat::Raw))->toBe('USAAA2000000')
        ->and($number->format(IsrcFormat::Masked))->toBe('U**********0')
        ->and($number->format(IsrcFormat::Separated))->toBe('US-AAA-20-00000')
        ->and(Isrc::corroboration())->toBe([])
        ->and((new ReflectionClass(Isrc::class))->isFinal())->toBeTrue()
        ->and((new ReflectionClass(Isrc::class))->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $format): string => $format->name, IsrcFormat::cases()))->toBe(['Raw', 'Masked', 'Separated']);
});

it('folds ASCII code letters and accepts only compact or exact printed grouping', function (): void {
    foreach (['USAAA2000000', 'usaaa2000000', 'UsAaA2000000', 'US-AAA-20-00000', 'us-aAa-20-00000'] as $input) {
        foreach ([$input, 'ISRC '.$input, " \t\r\n\v\fISRC ".$input."\f\v\n\r\t ", str_repeat(' ', 128 - strlen($input)).$input] as $decorated) {
            $number = Isrc::parse($decorated);
            expect($number->compact())->toBe('USAAA2000000')->and(Isrc::tryParse($decorated)?->compact())->toBe('USAAA2000000')
                ->and(Isrc::isValid($decorated))->toBeTrue()->and(Isrc::check($decorated))->toBeNull()
                ->and(Isrc::parse($number->format(IsrcFormat::Separated))->compact())->toBe('USAAA2000000');
        }
    }
});

it('validates every October 2026 agency member and refuses every other two-letter token', function (): void {
    $members = isrcNativeFixture()['agency_codes'];
    foreach (range('A', 'Z') as $first) {
        foreach (range('A', 'Z') as $second) {
            $agency = $first.$second;
            // Year25 leaves the separately qualified TC cutoff out of this membership test.
            $expected = in_array($agency, $members, true) ? null : GenericInvalidReason::InvalidComponent;
            expect(Isrc::check($agency.'A0Z2500000'))->toBe($expected);
        }
    }
});

it('retains exceptional worldwide US and historical agency families without ISO country inference', function (): void {
    foreach (['US', 'QM', 'QZ', 'QT', 'QN', 'VV', 'XK', 'CP', 'DG', 'ZZ', 'YU', 'CS', 'IM', 'PR', 'QX', 'UK', 'GX', 'FX', 'BC', 'BK', 'BP', 'BX', 'QR', 'CB', 'KS', 'ZB'] as $agency) {
        foreach (['00', '25', '26', '27', '99'] as $year) {
            expect(Isrc::parse($agency.'A0Z'.$year.'00000')->compact())->toBe($agency.'A0Z'.$year.'00000');
        }
    }
});

it('applies only the exact TC reference-year restriction and retains previous TC shapes', function (): void {
    foreach (range(0, 99) as $year) {
        $raw = 'TCABC'.str_pad((string) $year, 2, '0', STR_PAD_LEFT).'99999';
        expect(Isrc::check($raw))->toBe($year < 26 ? null : GenericInvalidReason::InvalidComponent);
    }
    foreach (['TCABC2500000', 'TC-ABC-25-00000'] as $input) {
        expect(Isrc::isValid($input))->toBeTrue();
    }
    expect(Isrc::check('TC-ABC-26-00000'))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Isrc::check('tc-abc-27-00000'))->toBe(GenericInvalidReason::InvalidComponent);
});

it('refuses only the two qualified illustrative prefixes and keeps neighbouring prefixes structural', function (): void {
    foreach (isrcNativeFixture()['nonallocatable_prefixes'] as $prefix) {
        foreach (['00', '20', '99'] as $year) {
            foreach (['00000', '99999'] as $designation) {
                expect(Isrc::check($prefix.$year.$designation))->toBe(GenericInvalidReason::InvalidComponent);
            }
        }
    }
    foreach (['USS1Y', 'USS1X', 'USS10', 'JMK41', 'JMK4O'] as $prefix) {
        expect(Isrc::check($prefix.'2000000'))->toBeNull();
    }
});

it('distinguishes the actual handbook fabrication from the webpage syntax illustration', function (): void {
    foreach (isrcNativeFixture()['illustrations'] as $row) {
        expect($row['value'])->toMatch('/\A[A-Z]{2}[A-Z0-9]{3}[0-9]{7}\z/D')
            ->and($row['syntax'])->toBeTrue()->and($row['agency_member'])->toBeFalse()
            ->and(Isrc::check($row['value']))->toBe(GenericInvalidReason::InvalidComponent)
            ->and(Isrc::check($row['printed']))->toBe(GenericInvalidReason::InvalidComponent);
    }
});

it('preserves every designation boundary and adds neither allocation nor checksum rules', function (): void {
    foreach (isrcNativeFixture()['constructed'] as $raw) {
        expect(Isrc::parse($raw)->compact())->toBe($raw);
    }
    foreach (range(0, 9) as $last) {
        expect(Isrc::check('USAAA200000'.$last))->toBeNull();
    }
    foreach (['00000', '00001', '00013', '23800', '23899', '99999'] as $designation) {
        expect(Isrc::parse('USAAA20'.$designation)->compact())->toBe('USAAA20'.$designation);
    }
});

it('retains all reference-year digits without deriving a calendar date or holder facts', function (): void {
    foreach (range(0, 99) as $year) {
        $raw = 'USAAA'.str_pad((string) $year, 2, '0', STR_PAD_LEFT).'00000';
        expect(Isrc::parse($raw)->compact())->toBe($raw);
    }
    foreach (['getCountry', 'getNationality', 'getOwner', 'getLabel', 'getArtist', 'getTitle', 'getRecordingDate', 'getReleaseDate', 'getCopyrightDate', 'getAssignmentDate', 'getYear', 'getReferenceYear', 'getStatus', 'isRegistered'] as $getter) {
        expect(method_exists(Isrc::class, $getter))->toBeFalse();
    }
});

it('refuses malformed ISRC fields envelopes Unicode and excess input with typed safe failures', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    $bad = [
        ['', $format], [' ', $format], ['0', $length], ['USAAA200000', $length], ['USAAA20000000', $length],
        ['1SAAA2000000', $format], ['U1AAA2000000', $format], ['USAAAZ000000', $format], ['USAAA2Z00000', $format],
        ['USAAA20Z0000', $format], ['USAAA200Z000', $format], ['USAAA2000Z00', $format], ['USAAA20000Z0', $format], ['USAAA200000Z', $format],
        ['ISRCUSAAA2000000', $format], ['isrc USAAA2000000', $format], ['ISRC  USAAA2000000', $format], ["ISRC\tUSAAA2000000", $format],
        ['ISRC ISRC USAAA2000000', $format], ['US AAA 20 00000', $format], ['US-AAA 20-00000', $format],
        ['US-AAA-2-000000', $format], ['USA-AA-20-00000', $format], ['U-SAAA-20-00000', $format], ['US-AA-A20-00000', $format],
        ['US-AAA-20-0000', $format], ['US-AAA-20-000000', $format], ['US--AAA-20-00000', $format], ['US.AAA.20.00000', $format],
        ['US/AAA/20/00000', $format], ['-USAAA2000000', $format], ['USAAA2000000-', $format], ['USAAA2000000 extra', $format],
        ["\0USAAA2000000", $format], ["\u{00A0}USAAA2000000", $format], ["U\u{0405}AAA2000000", $format],
        ["USAAA2\u{FF10}00000", $format], ["US\u{2010}AAA-20-00000", $format], [str_repeat(' ', 117).'USAAA2000000', InputRejection::TooLarge],
        [str_repeat('-', 129), InputRejection::TooLarge],
    ];
    foreach ($bad as [$input, $reason]) {
        expect(Isrc::check($input))->toBe($reason)->and(Isrc::isValid($input))->toBeFalse()->and(Isrc::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'constructor' ? new Isrc($input) : Isrc::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidIsrcException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
            if (strlen($input) > 3) {
                expect($error->getMessage())->not->toContain($input);
            }
        }
    }
});

it('protects actual ISRC TypeError and invalid-input traces including format arguments', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-isrc-marker-918472';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Isrc::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Isrc([$marker]) : Isrc::$method([$marker]);
                test()->fail('ISRC must reject wrongly typed input.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Isrc::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        foreach (['input' => static fn () => Isrc::parse(' ISRC US-AAA-2Z-00000 '), 'format' => static fn () => Isrc::parse('USAAA2000000')->format([$marker])] as $invoke) {
            try {
                $invoke();
                test()->fail('Invalid input or format must throw.');
            } catch (Stdnum\InvalidNumberException|TypeError $error) {
                expect((string) $error)->not->toContain($marker)->not->toContain('US-AAA-2Z-00000');
                foreach ($error->getTrace() as $frame) {
                    if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && ($frame['args'] ?? []) !== []) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
