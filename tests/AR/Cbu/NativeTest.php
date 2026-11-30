<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Cbu;
use Stdnum\AR\CbuFormat;
use Stdnum\AR\InvalidCbuException;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function cbuNativeFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['identity'])->toBe('ar.cbu');

    return $data;
}

beforeEach(function (): void {
    expect(class_exists(Cbu::class))->toBeTrue();
});

it('preserves the BCRA illustrative CBU and exact fixed width fields', function (): void {
    $raw = '0110138202011100377664';
    expect(cbuNativeFixture()['official_examples'])->toHaveCount(1)
        ->and(cbuNativeFixture()['official_examples'][0]['value'])->toBe($raw)
        ->and(Cbu::corroboration())->toBe([Corroboration::Checksum])
        ->and(is_subclass_of(Cbu::class, SemanticExtractor::class))->toBeTrue()
        ->and(Cbu::check($raw))->toBeNull()->and(Cbu::isValid($raw))->toBeTrue();
    foreach ([new Cbu($raw), Cbu::parse($raw), Cbu::tryParse($raw)] as $number) {
        expect($number)->toBeInstanceOf(Cbu::class)->and($number->value)->toBe($raw)
            ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"0110138202011100377664"')
            ->and($number->getInstitutionCode())->toBe('011')->and($number->getBranchCode())->toBe('0138')
            ->and($number->getAccountIdentification())->toBe('0201110037766')
            ->and($number->getFirstCheckDigit())->toBe('2')->and($number->getSecondCheckDigit())->toBe('4')
            ->and($number->format())->toBe($raw)->and($number->format(CbuFormat::Raw))->toBe($raw)
            ->and($number->format(CbuFormat::Masked))->toBe(str_repeat('*', 22));
    }
    $example = cbuNativeFixture()['official_block_example'];
    // The complete first block is the independently published A2741 example;
    // the second is CIMPRA016's separate worked block, not an issued account.
    expect(Cbu::parse('01101382'.$example['body'].$example['control'])->getSecondCheckDigit())->toBe('6');
});

it('checks both independent full block congruences and all ten controls per block', function (): void {
    $fixture = cbuNativeFixture();
    expect($fixture['controls'])->toHaveCount(20)->and($fixture['positions'])->toHaveCount(20)->and($fixture['edges'])->toHaveCount(5);
    $seen = [[], []];
    foreach (array_merge($fixture['controls'], $fixture['positions'], $fixture['edges']) as $raw) {
        $number = Cbu::parse($raw);
        expect($number->compact())->toBe($raw)
            ->and($number->getInstitutionCode())->toBe(substr($raw, 0, 3))
            ->and($number->getBranchCode())->toBe(substr($raw, 3, 4))
            ->and($number->getAccountIdentification())->toBe(substr($raw, 8, 13))
            ->and($number->getFirstCheckDigit())->toBe($raw[7])->and($number->getSecondCheckDigit())->toBe($raw[21]);
        foreach ([7, 21] as $block => $position) {
            $seen[$block][$raw[$position]] = true;
            foreach (range(0, 9) as $control) {
                expect(Cbu::check(substr_replace($raw, (string) $control, $position, 1)))
                    ->toBe((string) $control === $raw[$position] ? null : GenericInvalidReason::InvalidChecksum);
            }
        }
    }
    foreach ($seen as $controls) {
        ksort($controls);
        expect(array_keys($controls))->toBe(range(0, 9));
    }
});

it('rejects positional substitutions and swapped controls without mixing the blocks', function (): void {
    $raw = '0110138202011100377664';
    for ($position = 0; $position < 22; $position++) {
        foreach (range(0, 9) as $digit) {
            if ((string) $digit === $raw[$position]) {
                continue;
            }
            $changed = substr_replace($raw, (string) $digit, $position, 1);
            expect(Cbu::check($changed))->toBe(GenericInvalidReason::InvalidChecksum)
                ->and(Cbu::tryParse($changed))->toBeNull()->and(Cbu::isValid($changed))->toBeFalse();
        }
    }
    $swapped = substr_replace(substr_replace($raw, '4', 7, 1), '2', 21, 1);
    expect(Cbu::check($swapped))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('separates the authoritative virtual marker without imposing CBU account or branch allocation', function (): void {
    foreach (cbuNativeFixture()['virtual_marker'] as $raw) {
        expect(Cbu::check($raw))->toBe(GenericInvalidReason::InvalidComponent)
            ->and(Cbu::isValid($raw))->toBeFalse()->and(Cbu::tryParse($raw))->toBeNull();
    }
    foreach (cbuNativeFixture()['edges'] as $raw) {
        expect(Cbu::check($raw))->toBeNull();
    }
});

it('rejects non ASCII non canonical and wrong width CBU text with safe typed errors', function (): void {
    $raw = '0110138202011100377664';
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    foreach ([
        ['', $format], [' ', $format], ['0', $length], [substr($raw, 1), $length], ['0'.$raw, $length],
        [' '.$raw, $format], [$raw.' ', $format], ["\t".$raw, $format], [$raw."\n", $format],
        ['01101382 02011100377664', $format], ["01101382\n02011100377664", $format],
        ['011-0138-2-0201110037766-4', $format], ['AR'.$raw, $format],
        ['０'.substr($raw, 1), $format], ['٠'.substr($raw, 1), $format],
        [substr($raw, 0, 21).'A', $format], ['+'.$raw, $format], [$raw."\0", $format], [$raw."\u{00A0}", $format],
        [str_repeat('0', 128), $length], [str_repeat('0', 129), InputRejection::TooLarge], [str_repeat(' ', 129), InputRejection::TooLarge],
        ['0110138202011100377665', GenericInvalidReason::InvalidChecksum],
        ['0110138302011100377664', GenericInvalidReason::InvalidChecksum],
        ['0000000000000000000000', GenericInvalidReason::InvalidComponent],
    ] as [$input, $reason]) {
        expect(Cbu::check($input))->toBe($reason)->and(Cbu::isValid($input))->toBeFalse()->and(Cbu::tryParse($input))->toBeNull();
        foreach (['construct', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'construct' ? new Cbu($input) : Cbu::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidCbuException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
        }
    }
});

it('protects CBU native string and format errors before PHP type checks', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-cbu-input-184937';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Cbu::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Cbu([$marker]) : Cbu::$method([$marker]);
                test()->fail('CBU input must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cbu::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Cbu::parse('0110138202011100377664')->format([$marker]);
            test()->fail('Wrong CBU format type must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cbu::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
