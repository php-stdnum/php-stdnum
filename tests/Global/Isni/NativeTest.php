<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidIsniException;
use Stdnum\Global\Isni;
use Stdnum\Global\IsniFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function isniNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['standard'])->toBe('ISO 27729:2024')
        ->and($fixture['edition'])->toBe(2)->and($fixture['body_width'])->toBe(15)->and($fixture['canonical_width'])->toBe(16)
        ->and($fixture['weights'])->toBe([10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2])
        ->and($fixture['check_weight'])->toBe(1)->and($fixture['target_remainder'])->toBe(1)
        ->and($fixture['official_examples'])->toHaveCount(1)->and($fixture['controls'])->toHaveCount(11)
        ->and($fixture['residuals'])->toHaveCount(11)->and($fixture['positional'])->toHaveCount(150)
        ->and($fixture['boundaries'])->toHaveCount(16);

    return $fixture;
}

function isniIndependentAggregate(#[SensitiveParameter] string $value): int
{
    $sum = $value[15] === 'X' ? 10 : (int) $value[15];
    foreach ([10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2] as $index => $weight) {
        $sum += (int) $value[$index] * $weight;
    }

    return $sum;
}

function isniIndependentIterative(#[SensitiveParameter] string $body): string
{
    $remainder = 0;
    foreach (str_split($body) as $digit) {
        $remainder = (($remainder + (int) $digit) * 2) % 11;
    }
    $control = (12 - $remainder) % 11;

    return $control === 10 ? 'X' : (string) $control;
}

it('retains immutable opaque ISNI canonical value and exact official printed blocks', function (): void {
    $number = new Isni('1422458635730476');
    expect($number->value)->toBe('1422458635730476')->and($number->value())->toBe('1422458635730476')
        ->and($number->compact())->toBe('1422458635730476')->and((string) $number)->toBe('1422458635730476')
        ->and($number->jsonSerialize())->toBe('1422458635730476')->and(json_encode($number))->toBe('"1422458635730476"')
        ->and($number->format())->toBe('1422458635730476')->and($number->format(IsniFormat::Raw))->toBe('1422458635730476')
        ->and($number->format(IsniFormat::Separated))->toBe('1422 4586 3573 0476')
        ->and($number->format(IsniFormat::Printed))->toBe('ISNI 1422 4586 3573 0476')
        ->and($number->format(IsniFormat::Masked))->toBe('1**************6')
        ->and(Isni::corroboration())->toBe([Corroboration::Checksum])
        ->and((new ReflectionClass(Isni::class))->isFinal())->toBeTrue()
        ->and((new ReflectionClass(Isni::class))->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $format): string => $format->name, IsniFormat::cases()))->toBe(['Raw', 'Masked', 'Separated', 'Printed']);
});

it('uses the corrected 2024 Annex A calculation and both independently formulated controls', function (): void {
    $fixture = isniNativeFixture();
    $row = $fixture['official_examples'][0];
    expect($row['status'])->toBe('structural_illustration')->and($row['value'])->toBe('1422458635730476')
        ->and($row['body_sum'])->toBe(314)->and($row['control'])->toBe(6)->and($row['complete_sum'])->toBe(320)
        ->and($row['remainder'])->toBe(1)->and(320 % 11)->toBe(1)->and(isniIndependentAggregate($row['value']))->toBe(320)
        ->and(isniIndependentIterative(substr($row['value'], 0, 15)))->toBe('6')
        ->and(Isni::parse($row['printed'])->compact())->toBe($row['value']);
    foreach (array_merge(array_column($fixture['controls'], 'value'), $fixture['positional'], $fixture['boundaries']) as $value) {
        expect(isniIndependentAggregate($value) % 11)->toBe(1)
            ->and(isniIndependentIterative(substr($value, 0, 15)))->toBe($value[15])
            ->and(Isni::check($value))->toBeNull();
    }
});

it('covers every MOD11 residual and all eleven final control characters including zero and X', function (): void {
    $fixture = isniNativeFixture();
    expect(array_column($fixture['controls'], 'control'))->toBe(str_split('0123456789X'))
        ->and(array_column($fixture['residuals'], 'body_remainder'))->toBe(range(0, 10));
    foreach ($fixture['controls'] as $row) {
        expect(Isni::parse($row['value'])->compact())->toBe($row['value']);
        foreach (str_split('0123456789X') as $control) {
            $value = $row['body'].$control;
            expect(Isni::check($value))->toBe($control === $row['control'] ? null : GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('permits X only at the terminal position and preserves all significant zeros without invented prefix exclusions', function (): void {
    expect(Isni::parse('0000000000000001')->compact())->toBe('0000000000000001')
        ->and(Isni::parse('000000000000001X')->compact())->toBe('000000000000001X')
        ->and(Isni::parse('000000000000001x')->compact())->toBe('000000000000001X')
        ->and(Isni::parse('0000000000000060')->compact())->toBe('0000000000000060');
    foreach (isniNativeFixture()['boundaries'] as $value) {
        expect(Isni::parse($value)->compact())->toBe($value)->and(strlen($value))->toBe(16);
    }
    foreach (range(0, 14) as $position) {
        foreach (['X', 'x'] as $interior) {
            $bad = substr_replace('1422458635730476', $interior, $position, 1);
            expect(Isni::check($bad))->toBe(GenericInvalidReason::InvalidFormat);
        }
    }
});

it('accepts only compact or four exact single space blocks and an optional uppercase ISNI marker', function (): void {
    foreach (['1422458635730476', '1422 4586 3573 0476', '000000000000001X', '0000 0000 0000 001X', '000000000000001x', '0000 0000 0000 001x'] as $base) {
        $expected = strtr(str_replace(' ', '', $base), ['x' => 'X']);
        foreach ([$base, 'ISNI '.$base, " \t\r\n\v\fISNI ".$base."\f\v\n\r\t ", str_repeat(' ', 128 - strlen($base)).$base] as $input) {
            $number = Isni::parse($input);
            expect($number->compact())->toBe($expected)->and(Isni::tryParse($input)?->compact())->toBe($expected)
                ->and(Isni::isValid($input))->toBeTrue()->and(Isni::check($input))->toBeNull()
                ->and(Isni::parse($number->format(IsniFormat::Separated))->compact())->toBe($expected)
                ->and(Isni::parse($number->format(IsniFormat::Printed))->compact())->toBe($expected);
        }
    }
});

it('refuses malformed delimiters wrong widths Unicode and excess original bytes with safe typed reasons', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    $bad = [
        ['', $format], [' ', $format], ['0', $length], ['1X', $length], ['142245863573047', $length], ['01422458635730476', $length],
        ['1422458635730477', GenericInvalidReason::InvalidChecksum],
        ['ISNI1422458635730476', $format], ['isni 1422458635730476', $format], ['ISNI  1422458635730476', $format],
        ["ISNI\t1422458635730476", $format], ['ISNI ISNI 1422458635730476', $format],
        ['1422-4586-3573-0476', $format], ['1422 4586-3573 0476', $format], ['1422  4586 3573 0476', $format],
        ["1422\t4586 3573 0476", $format], ["1422\n4586 3573 0476", $format],
        ['142 2458 6357 30476', $format], ['14224586 35730476', $format], ['1422 4586 3573 047', $format],
        ['1422458635730476 extra', $format], ['1422458635730476.', $format], ['1422/4586/3573/0476', $format],
        ["\0".'1422458635730476', $format], ["\u{00A0}".'1422458635730476', $format],
        ["\u{FF11}".'422458635730476', $format], ["\u{0661}".'422458635730476', $format],
        ['000000000000001' . "\u{FF38}", $format], ['0000 0000 0000 001 X', $format],
        [str_repeat(' ', 113).'1422458635730476', InputRejection::TooLarge], [str_repeat('-', 129), InputRejection::TooLarge],
    ];
    foreach ($bad as [$input, $reason]) {
        expect(Isni::check($input))->toBe($reason)->and(Isni::isValid($input))->toBeFalse()->and(Isni::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'constructor' ? new Isni($input) : Isni::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidIsniException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
            if (strlen($input) > 3) {
                expect($error->getMessage())->not->toContain($input);
            }
        }
    }
});

it('keeps ORCID URI and hyphenated spelling separate while numeric overlap proves no identity or assignment', function (): void {
    // Independently constructed arithmetic, not a person's published ORCID or ISNI.
    expect(Isni::parse('000000000000001X')->compact())->toBe('000000000000001X');
    foreach (['0000-0000-0000-001X', 'https://orcid.org/0000-0000-0000-001X', 'http://isni.org/isni/000000000000001X', 'https://isni.org/isni/000000000000001X', 'ORCID 000000000000001X'] as $input) {
        expect(Isni::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['getGender', 'getBirthDate', 'getCountry', 'getNationality', 'getLegalForm', 'getCreationYear', 'getHolderType', 'getPerson', 'getCompany', 'isPerson', 'isCompany', 'isAssigned', 'isRegistered', 'getStatus', 'getPseudonym', 'toOrcid', 'toIsrc', 'toIswc', 'toLei'] as $method) {
        expect(method_exists(Isni::class, $method))->toBeFalse();
    }
});

it('protects actual ISNI input and TypeError trace arguments including misused native formats', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-isni-marker-874291';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Isni::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Isni([$marker]) : Isni::$method([$marker]);
                test()->fail('ISNI must refuse wrongly typed input.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Isni::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        foreach ([static fn () => Isni::parse(' ISNI 1422 4586 3573 0477 '), static fn () => Isni::parse('1422458635730476')->format([$marker])] as $invoke) {
            try {
                $invoke();
                test()->fail('Wrong control or format must throw.');
            } catch (Stdnum\InvalidNumberException|TypeError $error) {
                expect((string) $error)->not->toContain($marker)->not->toContain('1422 4586 3573 0477');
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
