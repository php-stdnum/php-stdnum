<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidIswcException;
use Stdnum\Global\Iswc;
use Stdnum\Global\IswcFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function iswcNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['ordinary_prefix'])->toBe('T')
        ->and($fixture['work_range'])->toBe(['000000001', '999999999'])
        ->and($fixture['work_width'])->toBe(9)->and($fixture['canonical_width'])->toBe(11)
        ->and($fixture['weights'])->toBe(range(1, 9))->and($fixture['prefix_contribution'])->toBe(1)
        ->and($fixture['official_examples'])->toHaveCount(1)->and($fixture['controls'])->toHaveCount(10)
        ->and($fixture['positional'])->toHaveCount(36)->and($fixture['boundaries'])->toHaveCount(16);

    return $fixture;
}

function iswcIndependentAggregate(#[SensitiveParameter] string $value): int
{
    // Full-code aggregate, independent of the production body-completion helper.
    $digits = array_map('intval', str_split(substr($value, 1)));
    $products = array_map(static fn (int $digit, int $weight): int => $digit * $weight, $digits, [1, 2, 3, 4, 5, 6, 7, 8, 9, 1]);

    return 1 + array_sum($products);
}

it('retains an immutable musical work identity with exact canonical and printed presentations', function (): void {
    $number = new Iswc('T0345246801');
    expect($number->value)->toBe('T0345246801')->and($number->value())->toBe('T0345246801')
        ->and($number->compact())->toBe('T0345246801')->and((string) $number)->toBe('T0345246801')
        ->and($number->jsonSerialize())->toBe('T0345246801')->and(json_encode($number))->toBe('"T0345246801"')
        ->and($number->format())->toBe('T0345246801')->and($number->format(IswcFormat::Raw))->toBe('T0345246801')
        ->and($number->format(IswcFormat::Masked))->toBe('T*********1')
        ->and($number->format(IswcFormat::Separated))->toBe('T-034.524.680-1')
        ->and($number->format(IswcFormat::Printed))->toBe('ISWC T-034.524.680-1')
        ->and(Iswc::corroboration())->toBe([Corroboration::Checksum])
        ->and((new ReflectionClass(Iswc::class))->isFinal())->toBeTrue()
        ->and((new ReflectionClass(Iswc::class))->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $format): string => $format->name, IswcFormat::cases()))->toBe(['Raw', 'Masked', 'Separated', 'Printed']);
});

it('accepts only compact dotted or unsplit body grouping with an exact optional uppercase marker', function (): void {
    foreach (['T0345246801', 't0345246801', 'T-034.524.680-1', 't-034.524.680-1', 'T-034524680-1', 't-034524680-1'] as $input) {
        foreach ([$input, 'ISWC '.$input, " \t\r\n\v\fISWC ".$input."\f\v\n\r\t ", str_repeat(' ', 128 - strlen($input)).$input] as $decorated) {
            $number = Iswc::parse($decorated);
            expect($number->compact())->toBe('T0345246801')->and(Iswc::tryParse($decorated)?->compact())->toBe('T0345246801')
                ->and(Iswc::isValid($decorated))->toBeTrue()->and(Iswc::check($decorated))->toBeNull()
                ->and(Iswc::parse($number->format(IswcFormat::Separated))->compact())->toBe('T0345246801')
                ->and(Iswc::parse($number->format(IswcFormat::Printed))->compact())->toBe('T0345246801');
        }
    }
});

it('matches the official illustration and independent complete weighted aggregates', function (): void {
    $fixture = iswcNativeFixture();
    $row = $fixture['official_examples'][0];
    expect($row['status'])->toBe('structural_illustration')->and($row['value'])->toBe('T0345246801')
        ->and($row['printed'])->toBe('ISWC T-034.524.680-1')->and($row['body_sum'])->toBe(178)
        ->and($row['prefix_sum'])->toBe(179)->and(iswcIndependentAggregate($row['value']))->toBe(180)
        ->and(Iswc::parse($row['printed'])->compact())->toBe($row['value']);
    foreach (array_merge(array_column($fixture['controls'], 'value'), $fixture['positional'], $fixture['boundaries']) as $raw) {
        expect(iswcIndependentAggregate($raw) % 10)->toBe(0)->and(Iswc::check($raw))->toBeNull();
        foreach (range(0, 9) as $control) {
            if ((string) $control !== $raw[10]) {
                expect(Iswc::check(substr($raw, 0, -1).$control))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
    $controls = array_column($fixture['controls'], 'control');
    sort($controls);
    expect(implode('', $controls))->toBe('0123456789');
});

it('requires a positive nine digit work number while preserving every significant leading zero', function (): void {
    foreach (iswcNativeFixture()['boundaries'] as $raw) {
        expect(Iswc::parse($raw)->compact())->toBe($raw)->and(strlen($raw))->toBe(11)
            ->and((int) substr($raw, 1, 9))->toBeGreaterThan(0);
    }
    expect(Iswc::parse('T0000000010')->compact())->toBe('T0000000010')
        ->and(Iswc::parse('T9999999994')->compact())->toBe('T9999999994')
        ->and(Iswc::check('T0000000009'))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Iswc::check('T0000000000'))->toBe(GenericInvalidReason::InvalidComponent);
});

it('supports the qualified ordinary prefix alone without inventing a future namespace', function (): void {
    foreach (array_merge(range('A', 'Z'), range(0, 9)) as $prefix) {
        $raw = $prefix.'0345246801';
        expect(Iswc::check($raw))->toBe($prefix === 'T' ? null : GenericInvalidReason::InvalidComponent);
    }
    foreach (['getTitle', 'getComposer', 'getAuthor', 'getPublisher', 'getRightsOwner', 'getCopyright', 'getRoyalties', 'getReleaseDate', 'getRecordings', 'getNationality', 'getStatus', 'isRegistered', 'toIsrc', 'toIsmn'] as $getter) {
        expect(method_exists(Iswc::class, $getter))->toBeFalse();
    }
});

it('does not ratify the usage webpage illustrative control discrepancy or infer an assignment', function (): void {
    $row = iswcNativeFixture()['usage_discrepancy'];
    expect($row['printed'])->toBe('T-345246800-1')->and($row['prefix_sum'])->toBe(147)
        ->and($row['expected_control'])->toBe('3')->and($row['corrected_constructed'])->toBe('T3452468003')
        ->and(Iswc::check($row['printed']))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(Iswc::parse('T-345246800-3')->compact())->toBe($row['corrected_constructed']);
});

it('refuses malformed ISWC fields grouping markers Unicode and excess original bytes with safe typed reasons', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    $bad = [
        ['', $format], [' ', $format], ['0', $length], ['T', $length], ['T034524680', $length], ['T00345246801', $length],
        ['T034524680X', $format], ['T03452468O1', $format], ['T0345246A01', $format],
        ['ISWCT0345246801', $format], ['iswc T0345246801', $format], ['ISWC  T0345246801', $format], ["ISWC\tT0345246801", $format],
        ['ISWC ISWC T0345246801', $format], ['T 034524680 1', $format], ['T-034-524-680-1', $format],
        ['T034.524.6801', $format], ['T-034.524680-1', $format], ['T-034524.680-1', $format],
        ['T-03.452.4680-1', $format], ['T-0034.524.680-1', $format], ['T-034.524.68-1', $format],
        ['T.034.524.680.1', $format], ['T-034.524.680.1', $format], ['T034524680-1', $format],
        ['T--034.524.680-1', $format], ['T-034.524.680--1', $format], ['-T0345246801', $format],
        ['T0345246801-', $format], ['T/034524680/1', $format], ['T0345246801 extra', $format],
        ["\0T0345246801", $format], ["\u{00A0}T0345246801", $format], ["\u{03A4}0345246801", $format],
        ["T\u{FF10}345246801", $format], ["T-034\u{FF0E}524.680-1", $format], ["T\u{2010}034.524.680-1", $format],
        [str_repeat(' ', 118).'T0345246801', InputRejection::TooLarge], [str_repeat('-', 129), InputRejection::TooLarge],
    ];
    foreach ($bad as [$input, $reason]) {
        expect(Iswc::check($input))->toBe($reason)->and(Iswc::isValid($input))->toBeFalse()->and(Iswc::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'constructor' ? new Iswc($input) : Iswc::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidIswcException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
            if (strlen($input) > 3) {
                expect($error->getMessage())->not->toContain($input);
            }
        }
    }
});

it('protects actual ISWC TypeError and validation traces including native format arguments', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-iswc-marker-874291';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Iswc::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Iswc([$marker]) : Iswc::$method([$marker]);
                test()->fail('ISWC must reject wrongly typed input.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Iswc::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        foreach ([static fn () => Iswc::parse(' ISWC T-034.524.680-2 '), static fn () => Iswc::parse('T0345246801')->format([$marker])] as $invoke) {
            try {
                $invoke();
                test()->fail('Wrong control or format must throw.');
            } catch (Stdnum\InvalidNumberException|TypeError $error) {
                expect((string) $error)->not->toContain($marker)->not->toContain('034.524.680-2');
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
