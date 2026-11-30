<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Gtin13;
use Stdnum\Global\InvalidIsmnException;
use Stdnum\Global\Ismn;
use Stdnum\Global\IsmnFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function ismnNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['official_examples'])->toHaveCount(5)
        ->and($fixture['controls'])->toHaveCount(10)->and($fixture['boundaries'])->toHaveCount(20)
        ->and($fixture['positional'])->toHaveCount(32)->and($fixture['zero_boundaries'])->toHaveCount(9);

    return $fixture;
}

function ismnIndependentSum(#[SensitiveParameter] string $value): int
{
    // Full-code right-to-left weighting, separate from the builder's body equation.
    $sum = 0;
    foreach (str_split(strrev($value)) as $position => $character) {
        $sum += ($character === 'M' ? 3 : (int) $character) * ($position % 2 === 0 ? 1 : 3);
    }

    return $sum;
}

it('retains one immutable current ISMN identity with lossless historical presentation', function (): void {
    foreach (ismnNativeFixture()['zero_boundaries'] as $raw) {
        foreach ([$raw, 'M'.substr($raw, 4)] as $input) {
            $number = new Ismn($input);
            expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                ->and((string) $number)->toBe($raw)->and(json_encode($number))->toBe('"'.$raw.'"')
                ->and($number->jsonSerialize())->toBe($raw)->and($number->format())->toBe($raw)
                ->and($number->format(IsmnFormat::Raw))->toBe($raw)
                ->and($number->format(IsmnFormat::Legacy))->toBe('M'.substr($raw, 4))
                ->and($number->format(IsmnFormat::Masked))->toBe($raw[0].'***********'.$raw[12])
                ->and(Ismn::parse($input)->compact())->toBe($raw)->and(Ismn::tryParse($input)?->compact())->toBe($raw)
                ->and(Ismn::isValid($input))->toBeTrue()->and(Ismn::check($input))->toBeNull();
        }
    }
    expect(Ismn::corroboration())->toBe([Corroboration::Checksum])
        ->and((new ReflectionClass(Ismn::class))->isFinal())->toBeTrue()
        ->and((new ReflectionClass(Ismn::class))->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $format): string => $format->name, IsmnFormat::cases()))->toBe(['Raw', 'Masked', 'Separated', 'Legacy']);
});

it('checks all ten ISMN controls and every body position independently in both widths', function (): void {
    $fixture = ismnNativeFixture();
    foreach (array_merge(array_column($fixture['controls'], 'value'), $fixture['positional']) as $raw) {
        expect(ismnIndependentSum($raw) % 10)->toBe(0)
            ->and(ismnIndependentSum('M'.substr($raw, 4)) % 10)->toBe(0)
            ->and(ismnIndependentSum($raw) - ismnIndependentSum('M'.substr($raw, 4)))->toBe(30);
        foreach ([$raw, 'M'.substr($raw, 4)] as $input) {
            expect(Ismn::check($input))->toBeNull();
            foreach (range(0, 9) as $control) {
                if ((string) $control !== substr($input, -1)) {
                    expect(Ismn::check(substr($input, 0, -1).$control))->toBe(GenericInvalidReason::InvalidChecksum);
                }
            }
        }
    }
});

it('replays exact competent ISMN illustrations while keeping publication assignment separate', function (): void {
    foreach (ismnNativeFixture()['official_examples'] as $row) {
        expect(Ismn::parse($row['value'])->compact())->toBe($row['value'])
            ->and(Ismn::parse('ISMN '.$row['printed'])->compact())->toBe($row['value'])
            ->and(Ismn::parse('M'.substr($row['value'], 4))->compact())->toBe($row['value'])
            ->and(ismnIndependentSum($row['value']) % 10)->toBe(0);
    }
});

it('uses every sourced registrant boundary without inferring allocation or rejecting zeros', function (): void {
    foreach (ismnNativeFixture()['boundaries'] as $row) {
        $number = Ismn::parse($row['value']);
        expect($number->format(IsmnFormat::Separated))->toBe($row['separated'])
            ->and($number->format(IsmnFormat::Legacy))->toBe($row['legacy'])
            ->and(Ismn::parse($row['separated'])->compact())->toBe($row['value']);
        $parts = explode('-', $row['separated']);
        $registrant = $parts[2];
        $item = $parts[3];
        $control = $parts[4];
        foreach ([
            '9790-'.$registrant.'-'.$item.'-'.$control,
            '979 0 '.$registrant.' '.$item.' '.$control,
            '9790 '.$registrant.' '.$item.' '.$control,
            '979-0 '.$registrant.' '.$item.' '.$control,
            'M-'.$registrant.'-'.$item.'-'.$control,
            'M '.$registrant.' '.$item.' '.$control,
            'M'.$registrant.'-'.$item.'-'.$control,
            'M'.$registrant.' '.$item.' '.$control,
        ] as $input) {
            expect(Ismn::parse($input)->compact())->toBe($row['value']);
        }
    }
});

it('accepts exactly one optional literal ISMN marker and bounded outer ASCII whitespace', function (): void {
    foreach (['9790230671187', 'M230671187', 'M-2306-7118-7', '979-0-2306-7118-7'] as $input) {
        foreach ([$input, 'ISMN '.$input, " \t\r\n\v\fISMN ".$input."\f\v\n\r\t ", str_repeat(' ', 128 - strlen($input)).$input] as $decorated) {
            expect(Ismn::parse($decorated)->compact())->toBe('9790230671187');
        }
    }
});

it('adjudicates inconsistent historical grouping without changing its correct checksum', function (): void {
    expect(ismnIndependentSum('9790345246805'))->toBe(100)->and(ismnIndependentSum('M345246805'))->toBe(70);
    foreach (ismnNativeFixture()['misgrouped'] as $input) {
        expect(Ismn::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
    expect(Ismn::parse('M-3452-4680-5')->compact())->toBe('9790345246805')
        ->and(Ismn::parse('979-0-3452-4680-5')->compact())->toBe('9790345246805');
});

it('refuses malformed ISMN grammar widths prefixes and controls with safe typed reasons', function (): void {
    $bad = [
        ['', GenericInvalidReason::InvalidFormat], [' ', GenericInvalidReason::InvalidFormat],
        ['0', GenericInvalidReason::InvalidLength], ['M', GenericInvalidReason::InvalidLength],
        ['230671187', GenericInvalidReason::InvalidLength], ['M23067118', GenericInvalidReason::InvalidLength],
        ['979023067118', GenericInvalidReason::InvalidLength], ['09790230671187', GenericInvalidReason::InvalidLength],
        ['9780230671188', GenericInvalidReason::InvalidComponent], ['9791230671186', GenericInvalidReason::InvalidComponent],
        ['0000000000000', GenericInvalidReason::InvalidComponent], ['9790230671188', GenericInvalidReason::InvalidChecksum],
        ['M230671188', GenericInvalidReason::InvalidChecksum], ['m230671187', GenericInvalidReason::InvalidFormat],
        ['M23067118X', GenericInvalidReason::InvalidFormat], ['979023067118X', GenericInvalidReason::InvalidFormat],
        ['ISMN9790230671187', GenericInvalidReason::InvalidFormat], ['ismn 9790230671187', GenericInvalidReason::InvalidFormat],
        ['ISMN  9790230671187', GenericInvalidReason::InvalidFormat], ["ISMN\t9790230671187", GenericInvalidReason::InvalidFormat],
        ['M-2306 7118-7', GenericInvalidReason::InvalidFormat], ['979-0-2306 7118-7', GenericInvalidReason::InvalidFormat],
        ['979 0-2306-7118-7', GenericInvalidReason::InvalidFormat], ['979-02306-7118-7', GenericInvalidReason::InvalidFormat],
        ['9790-230-67118-7', GenericInvalidReason::InvalidFormat], ['979-0-23067-118-7', GenericInvalidReason::InvalidFormat],
        ['9790  2306 7118 7', GenericInvalidReason::InvalidFormat], ['M--2306-7118-7', GenericInvalidReason::InvalidFormat],
        ['M.2306.7118.7', GenericInvalidReason::InvalidFormat], ['-M230671187', GenericInvalidReason::InvalidFormat],
        ['M230671187-', GenericInvalidReason::InvalidFormat], ["\0M230671187", GenericInvalidReason::InvalidFormat],
        ["\u{00A0}M230671187", GenericInvalidReason::InvalidFormat], ["\u{039C}230671187", GenericInvalidReason::InvalidFormat],
        ["M\u{FF12}30671187", GenericInvalidReason::InvalidFormat], ['9790-2306-7118-7-12345', GenericInvalidReason::InvalidFormat],
        [str_repeat(' ', 116).'9790230671187', InputRejection::TooLarge], [str_repeat('-', 129), InputRejection::TooLarge],
    ];
    foreach ($bad as [$input, $reason]) {
        expect(Ismn::check($input))->toBe($reason)->and(Ismn::isValid($input))->toBeFalse()->and(Ismn::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Ismn($input) : Ismn::parse($input);
                test()->fail('Malformed ISMN must throw its native exception.');
            } catch (Throwable $error) {
                expect($error::class)->toBe(InvalidIsmnException::class)->and($error->reason)->toBe($reason)
                    ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
                if (strlen($input) > 3) {
                    expect($error->getMessage())->not->toContain($input);
                }
            }
        }
    }
});

it('converts ISMN explicitly to the identical GTIN13 digits without recalculation or semantic merging', function (): void {
    foreach (array_merge(array_column(ismnNativeFixture()['official_examples'], 'value'), ismnNativeFixture()['positional']) as $raw) {
        foreach ([$raw, 'M'.substr($raw, 4)] as $input) {
            $number = Ismn::parse($input);
            $gtin = $number->toGtin13();
            expect($gtin::class)->toBe(Gtin13::class)->and($gtin->compact())->toBe($raw)
                ->and($number::class)->toBe(Ismn::class)->and($number->compact())->toBe($raw)
                ->and($number->format(IsmnFormat::Legacy))->toBe('M'.substr($raw, 4));
        }
    }
});

it('protects native ISMN validation arguments in actual wrongly typed and invalid traces', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-ismn-marker-925471';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Ismn::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Ismn([$marker]) : Ismn::$method([$marker]);
                test()->fail('ISMN must reject wrongly typed input.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Ismn::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Ismn::parse(' ISMN M-2306-7118-8 ');
            test()->fail('Wrong control must throw.');
        } catch (Stdnum\InvalidNumberException $error) {
            expect((string) $error)->not->toContain('2306-7118-8');
            foreach ($error->getTrace() as $frame) {
                if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && ($frame['args'] ?? []) !== []) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
