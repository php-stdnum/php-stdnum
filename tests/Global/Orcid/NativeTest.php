<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidOrcidException;
use Stdnum\Global\Isni;
use Stdnum\Global\Orcid;
use Stdnum\Global\OrcidFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function orcidSourceFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['identity'])->toBe('Open Researcher and Contributor ID')
        ->and($data['registry_id'])->toBe('global.orcid')->and($data['source_observed_date'])->toBe('2026-11-10')
        ->and($data['control_standard'])->toBe('ISO/IEC 7064:2003 MOD 11-2')
        ->and($data['comparison_standard'])->toBe('ISO 27729:2024 Annex A')
        ->and($data['body_width'])->toBe(15)->and($data['canonical_width'])->toBe(16)
        ->and($data['weights'])->toBe([10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2])
        ->and($data['check_weight'])->toBe(1)->and($data['target_remainder'])->toBe(1)
        ->and($data['official_examples'])->toHaveCount(3)->and($data['controls'])->toHaveCount(11)
        ->and($data['residuals'])->toHaveCount(11)->and($data['positional'])->toHaveCount(150)
        ->and($data['boundaries'])->toHaveCount(17);

    return $data;
}

function orcidWeightedSum(#[SensitiveParameter] string $raw): int
{
    $total = $raw[15] === 'X' ? 10 : (int) $raw[15];
    foreach ([10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2] as $index => $weight) {
        $total += (int) $raw[$index] * $weight;
    }

    return $total;
}

it('preserves compact ORCID core and explicitly constructs the recommended HTTPS URI', function (): void {
    $number = new Orcid('0000000218250097');
    expect($number->value)->toBe('0000000218250097')->and($number->value())->toBe('0000000218250097')
        ->and($number->compact())->toBe('0000000218250097')->and((string) $number)->toBe('0000000218250097')
        ->and($number->jsonSerialize())->toBe('0000000218250097')->and(json_encode($number))->toBe('"0000000218250097"')
        ->and($number->format())->toBe('0000000218250097')->and($number->format(OrcidFormat::Raw))->toBe('0000000218250097')
        ->and($number->format(OrcidFormat::Separated))->toBe('0000-0002-1825-0097')
        ->and($number->format(OrcidFormat::Uri))->toBe('https://orcid.org/0000-0002-1825-0097')
        ->and($number->format(OrcidFormat::Masked))->toBe('0**************7')
        ->and(Orcid::corroboration())->toBe([Corroboration::Checksum])
        ->and((new ReflectionClass(Orcid::class))->isFinal())->toBeTrue()
        ->and((new ReflectionClass(Orcid::class))->isReadOnly())->toBeTrue()
        ->and(array_column(OrcidFormat::cases(), 'name'))->toBe(['Raw', 'Masked', 'Separated', 'Uri']);
});

it('checks the three official illustrations with independent weighted and unreduced iterative arithmetic', function (): void {
    $source = orcidSourceFixture();
    expect(array_column($source['official_examples'], 'body_sum'))->toBe([148, 144, 211])
        ->and(array_column($source['official_examples'], 'control_value'))->toBe([7, 0, 10])
        ->and(array_column($source['official_examples'], 'complete_sum'))->toBe([155, 144, 221]);
    foreach ($source['official_examples'] as $row) {
        expect($row['status'])->toBe('official_structural_illustration')
            ->and(orcidWeightedSum($row['value']))->toBe($row['complete_sum'])
            ->and($row['complete_sum'] % 11)->toBe(1);
        $total = 0;
        foreach (str_split(substr($row['value'], 0, 15)) as $digit) {
            $total = ($total + (int) $digit) * 2;
        }
        expect((12 - $total % 11) % 11)->toBe($row['control_value']);
        foreach ([$row['value'], $row['grouped'], $row['uri']] as $input) {
            expect(Orcid::parse($input)->compact())->toBe($row['value'])
                ->and(Orcid::tryParse($input)?->compact())->toBe($row['value'])
                ->and(Orcid::isValid($input))->toBeTrue()->and(Orcid::check($input))->toBeNull();
        }
    }
    // The earlier generic-format illustration also independently has sum201+9=210.
    expect(Orcid::check('0000-0001-2345-6789'))->toBeNull();
});

it('covers all eleven ORCID control outcomes every body position and significant leading zeros', function (): void {
    $source = orcidSourceFixture();
    expect(array_column($source['controls'], 'control'))->toBe(str_split('0123456789X'))
        ->and(array_column($source['residuals'], 'body_remainder'))->toBe(range(0, 10));
    foreach ($source['controls'] as $row) {
        foreach (str_split('0123456789X') as $character) {
            expect(Orcid::check($row['body'].$character))->toBe($character === $row['control'] ? null : GenericInvalidReason::InvalidChecksum);
        }
    }
    foreach (array_merge($source['positional'], $source['boundaries']) as $raw) {
        $number = Orcid::parse($raw);
        expect(orcidWeightedSum($raw) % 11)->toBe(1)->and($number->compact())->toBe($raw)
            ->and(strlen($number->compact()))->toBe(16)
            ->and($number->format(OrcidFormat::Separated))->toBe(implode('-', str_split($raw, 4)));
    }
    expect(Orcid::parse('0000000000000001')->compact())->toBe('0000000000000001')
        ->and(Orcid::parse('000000000000001X')->compact())->toBe('000000000000001X');
    foreach (range(0, 14) as $position) {
        foreach (['X', 'x'] as $letter) {
            expect(Orcid::check(substr_replace('0000000218250097', $letter, $position, 1)))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});

it('accepts exact grouped and production URI forms with only qualified outer ASCII and bare final x tolerances', function (): void {
    foreach (['0000000218250097', '0000-0002-1825-0097', 'https://orcid.org/0000-0002-1825-0097', '000000021694233X', '000000021694233x', '0000-0002-1694-233x', 'https://orcid.org/0000-0002-1694-233X'] as $input) {
        $raw = str_contains($input, '1825') ? '0000000218250097' : '000000021694233X';
        foreach ([$input, " \t\r\n\v\f".$input."\f\v\n\r\t ", str_repeat(' ', 128 - strlen($input)).$input] as $form) {
            expect(Orcid::parse($form)->compact())->toBe($raw)->and(Orcid::check($form))->toBeNull();
            $number = Orcid::parse($form);
            expect(Orcid::parse($number->format(OrcidFormat::Separated))->compact())->toBe($raw)
                ->and(Orcid::parse($number->format(OrcidFormat::Uri))->compact())->toBe($raw);
        }
    }
});

it('refuses foreign sandbox malformed or escaped URI envelopes without fetching a URL', function (): void {
    $path = '0000-0002-1825-0097';
    foreach (['http://orcid.org/'.$path, 'HTTPS://orcid.org/'.$path, 'https://ORCID.ORG/'.$path, 'https://orcid.org:443/'.$path,
        'https://user@orcid.org/'.$path, 'https://orcid.org@evil.example/'.$path, 'https://evil.example/'.$path,
        'https://sandbox.orcid.org/'.$path, 'https://www.orcid.org/'.$path, 'https://orcid.org./'.$path,
        'https://orcid.org/'.$path.'/', 'https://orcid.org/'.$path.'?x=1', 'https://orcid.org/'.$path.'#fragment',
        'https://orcid.org/0000000218250097', 'https://orcid.org//'.$path, 'https://orcid.org/./'.$path,
        'https://orcid.org/%30'.$path, 'https://orcid.org/0000%2D0002-1825-0097', 'https://orcid.org/'.$path.'%00',
        'https://orcid.org/0000-0002-1694-233x', 'https://doi.org/'.$path, 'https://isni.org/isni/0000000218250097',
        'orcid.org/'.$path, 'ORCID '.$path, 'https://orcid.org/0000-0002-1825-009', "https://orcid.org/\n".$path,
        "https://orcid.org\\".$path] as $input) {
        expect(Orcid::check($input))->toBe(GenericInvalidReason::InvalidFormat)->and(Orcid::tryParse($input))->toBeNull();
    }
});

it('keeps exact typed failures and the original 128 byte bound before normalization', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    foreach ([['', $format], [' ', $format], ['0', $length], ['1X', $length], ['000000021825009', $length], ['00000002182500970', $length],
        ['0000000218250098', GenericInvalidReason::InvalidChecksum], ['0000 0002 1825 0097', $format], ['0000--0002-1825-0097', $format],
        ['000-00002-1825-0097', $format], ['0000-0002-1825-009', $format], ['00000002-18250097', $format], ['0000-0002 1825-0097', $format],
        ["0000\t0002-1825-0097", $format], ['0000000218250097.', $format], ["\0".'0000000218250097', $format],
        ["\u{00A0}".'0000000218250097', $format], ["\u{FF10}".'000000218250097', $format], ["\u{0660}".'000000218250097', $format],
        ['0000−0002-1825-0097', $format], ['000000021694233Ｘ', $format], [str_repeat(' ', 113).'0000000218250097', InputRejection::TooLarge],
        [str_repeat('-', 129), InputRejection::TooLarge], [str_repeat(' ', 92).'https://orcid.org/0000-0002-1825-0097', InputRejection::TooLarge]] as [$input, $reason]) {
        expect(Orcid::check($input))->toBe($reason)->and(Orcid::isValid($input))->toBeFalse()->and(Orcid::tryParse($input))->toBeNull();
        foreach (['construct', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'construct' ? new Orcid($input) : Orcid::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidOrcidException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
            if (strlen($input) > 3) {
                expect($error->getMessage())->not->toContain($input);
            }
        }
    }
});

it('retains distinct ORCID and ISNI objects despite shared structural control', function (): void {
    $raw = '000000000000001X'; // Independently constructed, never an issued-person observation.
    expect(Orcid::parse($raw)::class)->toBe(Orcid::class)->and(Isni::parse($raw)::class)->toBe(Isni::class)
        ->and(Orcid::parse('https://orcid.org/0000-0000-0000-001X')->compact())->toBe($raw)
        ->and(Isni::check('https://orcid.org/0000-0000-0000-001X'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Orcid::check('ISNI 0000 0000 0000 001X'))->toBe(GenericInvalidReason::InvalidFormat);
    foreach (['getGender', 'getBirthDate', 'getCountry', 'getNationality', 'getInstitution', 'getHolderType', 'isPerson', 'isCompany',
        'isAssigned', 'isAuthenticated', 'isRegistered', 'exists', 'getStatus', 'getResearcher', 'toIsni', 'toUri'] as $method) {
        expect(method_exists(Orcid::class, $method))->toBeFalse();
    }
});

it('protects actual ORCID validation and wrongly typed input or format trace arguments', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-orcid-trace-867492';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Orcid::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Orcid([$marker]) : Orcid::$method([$marker]);
                test()->fail('ORCID input must remain a typed string.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Orcid::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        foreach ([static fn () => Orcid::parse(' https://orcid.org/0000-0002-1825-0098 '), static fn () => Orcid::parse('0000000218250097')->format([$marker])] as $invoke) {
            try {
                $invoke();
                test()->fail('Wrong ORCID checksum or format must throw.');
            } catch (Stdnum\InvalidNumberException|TypeError $error) {
                expect((string) $error)->not->toContain($marker)->not->toContain('0000-0002-1825-0098');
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
