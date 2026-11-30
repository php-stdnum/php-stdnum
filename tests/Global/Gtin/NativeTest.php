<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Gtin12;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Gtin14;
use Stdnum\Global\Gtin8;
use Stdnum\Global\Internal\GtinChecksum;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\Verification\ExistenceVerifiable;

function gtinTypes(): array
{
    return [8 => Gtin8::class, 12 => Gtin12::class, 13 => Gtin13::class, 14 => Gtin14::class];
}

function gtinFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['widths'])->toBe([8, 12, 13, 14])
        ->and($data['official_examples'])->toHaveCount(8)->and($data['padding_pairs'])->toHaveCount(3)
        ->and($data['cases'])->toHaveCount(4)->and($data['indicator_values'])->toHaveCount(10);

    return $data;
}

function requireGtinType(string $class): void
{
    // An absent capability produces an assertion, never a bootstrap/class error.
    expect(class_exists($class))->toBeTrue();
}

function gtinIndependentSum(#[SensitiveParameter] string $value): int
{
    // Complete-code left-to-right parity, independently of body completion.
    $total = 0;
    foreach (str_split($value) as $position => $digit) {
        $total += (int) $digit * ((strlen($value) - $position) % 2 === 0 ? 3 : 1);
    }

    return $total;
}

it('preserves the exact immutable native GTIN width and privacy formats', function (int $width, string $class): void {
    requireGtinType($class);
    $case = array_values(array_filter(gtinFixture()['cases'], static fn (array $row): bool => $row['width'] === $width))[0];
    $raw = $case['leading_zero'];
    $number = new $class($raw);
    $format = 'Stdnum\\Global\\Gtin'.$width.'Format';
    $mask = $raw[0].str_repeat('*', $width - 2).substr($raw, -1);
    expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)
        ->and($number->compact())->toBe($raw)->and((string) $number)->toBe($raw)
        ->and($number->jsonSerialize())->toBe($raw)->and(json_encode($number))->toBe('"'.$raw.'"')
        ->and($number->format())->toBe($raw)->and($number->format($format::Raw))->toBe($raw)
        ->and($number->format($format::Masked))->toBe($mask)
        ->and($class::parse($raw)->compact())->toBe($raw)->and($class::tryParse($raw)?->compact())->toBe($raw)
        ->and($class::isValid($raw))->toBeTrue()->and($class::check($raw))->toBeNull()
        ->and($class::corroboration())->toBe([Corroboration::Checksum]);
    $reflection = new ReflectionClass($number);
    expect($reflection->isReadOnly())->toBeTrue()->and($reflection->isFinal())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, $format::cases()))->toBe(['Raw', 'Masked'])
        ->and($number)->not->toBeInstanceOf(ExistenceVerifiable::class)->not->toBeInstanceOf(NationalVatNumber::class);
    foreach (['getCountry', 'country', 'countryCode', 'getManufacturer', 'manufacturer', 'companyPrefix', 'itemReference', 'productCategory', 'brand', 'owner', 'isAssigned', 'isRegistered', 'isIssued', 'isVariableMeasure', 'packagingLevel', 'containedGtin', 'verify', 'to14Digits'] as $method) {
        expect(method_exists($class, $method))->toBeFalse();
    }
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('accepts independently frozen GS1 controls and every individual body position', function (int $width, string $class): void {
    requireGtinType($class);
    $case = array_values(array_filter(gtinFixture()['cases'], static fn (array $row): bool => $row['width'] === $width))[0];
    expect($case['controls'])->toHaveCount(10)->and($case['positional'])->toHaveCount(($width - 1) * 4);
    foreach ($case['controls'] as $row) {
        expect(substr($row['value'], -1))->toBe((string) $row['digit'])
            ->and(gtinIndependentSum($row['value']) % 10)->toBe(0)
            ->and($class::check($row['value']))->toBeNull();
        foreach (range(0, 9) as $other) {
            if ($other !== $row['digit']) {
                expect($class::check(substr($row['value'], 0, -1).$other))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
    foreach ($case['positional'] as $row) {
        expect($class::check($row['value']))->toBeNull()
            ->and(gtinIndependentSum($row['value']) % 10)->toBe(0);
    }
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('uses one independently checked GS1 MOD10 arithmetic implementation at every width', function (): void {
    expect(class_exists(GtinChecksum::class))->toBeTrue();
    foreach (gtinFixture()['cases'] as $case) {
        foreach (array_merge($case['controls'], $case['positional']) as $row) {
            $raw = $row['value'];
            expect(GtinChecksum::checkDigit(substr($raw, 0, -1)))->toBe((int) substr($raw, -1))
                ->and(GtinChecksum::isValid($raw))->toBeTrue();
            $wrong = substr($raw, 0, -1).(((int) substr($raw, -1) + 1) % 10);
            expect(GtinChecksum::isValid($wrong))->toBeFalse();
        }
    }
});

it('replays precisely attributed official numeric illustrations without claiming assignment', function (): void {
    $fixture = gtinFixture();
    expect(array_column($fixture['official_examples'], 'value'))->toBe([
        '95200002', '012345000058', '9521101530001',
        '00000095200002', '00012345000058', '09521101530001',
        '10614141123459', '80614141123458',
    ]);
    foreach ($fixture['official_examples'] as $row) {
        $class = gtinTypes()[$row['width']];
        requireGtinType($class);
        expect($class::check($row['value']))->toBeNull()->and(gtinIndependentSum($row['value']) % 10)->toBe(0);
    }
});

it('keeps all zeros leading zeros and special allocation shapes structurally valid', function (int $width, string $class): void {
    requireGtinType($class);
    $case = array_values(array_filter(gtinFixture()['cases'], static fn (array $row): bool => $row['width'] === $width))[0];
    foreach (array_merge([$case['all_zero'], $case['leading_zero']], array_column($case['prefix_values'], 'value')) as $raw) {
        expect($class::parse($raw)->compact())->toBe($raw)->and(strlen($raw))->toBe($width)
            ->and(gtinIndependentSum($raw) % 10)->toBe(0);
    }
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('proves fourteen-character padding equivalence while preserving the selected native width', function (): void {
    requireGtinType(Gtin14::class);
    foreach (gtinFixture()['padding_pairs'] as $row) {
        $class = gtinTypes()[$row['width']];
        requireGtinType($class);
        $raw = $class::parse($row['value']);
        $padded = Gtin14::parse($row['padded']);
        expect($raw->compact())->toBe($row['value'])->and(strlen($raw->compact()))->toBe($row['width'])
            ->and($padded->compact())->toBe($row['padded'])->and(strlen($padded->compact()))->toBe(14)
            ->and(str_pad($raw->compact(), 14, '0', STR_PAD_LEFT))->toBe($padded->compact())
            ->and(substr($padded->compact(), 14 - $row['width']))->toBe($raw->compact())
            ->and(gtinIndependentSum($row['value']) % 10)->toBe(0)
            ->and(gtinIndependentSum($row['padded']) % 10)->toBe(0)
            ->and($class::check($row['padded']))->toBe(GenericInvalidReason::InvalidLength)
            ->and(Gtin14::check($row['value']))->toBe(GenericInvalidReason::InvalidLength);
    }
});

it('accepts zero filler ordinary indicators and variable measure nine without semantic inference', function (): void {
    requireGtinType(Gtin14::class);
    foreach (gtinFixture()['indicator_values'] as $indicator => $raw) {
        expect($raw[0])->toBe((string) $indicator)->and(Gtin14::parse($raw)->compact())->toBe($raw)
            ->and(gtinIndependentSum($raw) % 10)->toBe(0);
    }
});

it('keeps UPC-E numeric ambiguity explicit and never silently expands barcode text', function (): void {
    requireGtinType(Gtin8::class);
    requireGtinType(Gtin12::class);
    $row = gtinFixture()['upce'];
    expect($row['text'])->toBe('01234558')->and($row['gtin12'])->toBe('012345000058')
        ->and(gtinIndependentSum($row['text']) % 10)->toBe(0)
        ->and(Gtin8::parse($row['text'])->compact())->toBe('01234558')
        ->and(Gtin12::check($row['text']))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Gtin12::parse($row['gtin12'])->compact())->toBe('012345000058')
        ->and(Gtin8::check($row['gtin12']))->toBe(GenericInvalidReason::InvalidLength);
});

it('replays one minimal regulator-published actual GS1 device identifier without status inference', function (): void {
    requireGtinType(Gtin14::class);
    expect(is_file(__DIR__.'/observed-products.json'))->toBeTrue();
    $data = json_decode(file_get_contents(__DIR__.'/observed-products.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['observations'])->toHaveCount(1);
    $row = $data['observations'][0];
    expect($row['gtin14'])->toBe('00763000274412')->and($row['issuing_agency'])->toBe('GS1')
        ->and($row['labeler'])->toBe('MEDTRONIC, INC.')
        ->and(Gtin14::parse($row['gtin14'])->compact())->toBe($row['gtin14'])
        ->and(gtinIndependentSum($row['gtin14']) % 10)->toBe(0);
});

it('accepts only bounded outer ASCII whitespace for every GTIN width', function (int $width, string $class): void {
    requireGtinType($class);
    $raw = str_repeat('0', $width);
    foreach ([" \t\r\n\v\f".$raw."\f\v\n\r\t ", str_repeat(' ', 128 - $width).$raw] as $input) {
        expect($class::parse($input)->compact())->toBe($raw);
    }
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('rejects malformed GTIN text with exact reason precedence and original input bound', function (int $width, string $class): void {
    requireGtinType($class);
    $raw = str_repeat('0', $width);
    $exceptionClass = 'Stdnum\\Global\\InvalidGtin'.$width.'Exception';
    $cases = [
        ['', GenericInvalidReason::InvalidFormat], [" \t\n\r\v\f", GenericInvalidReason::InvalidFormat],
        [substr($raw, 1), GenericInvalidReason::InvalidLength], [$raw.'0', GenericInvalidReason::InvalidLength],
        ['0', GenericInvalidReason::InvalidLength], [substr($raw, 1).'-', GenericInvalidReason::InvalidFormat],
        [substr($raw, 1).'1', GenericInvalidReason::InvalidChecksum],
        [' '.substr($raw, 1).'1 ', GenericInvalidReason::InvalidChecksum],
        [substr($raw, 1).'A', GenericInvalidReason::InvalidFormat],
        ['0 '.substr($raw, 1), GenericInvalidReason::InvalidFormat],
        ["0\t".substr($raw, 1), GenericInvalidReason::InvalidFormat],
        ['0-'.substr($raw, 1), GenericInvalidReason::InvalidFormat],
        ["\0".$raw, GenericInvalidReason::InvalidFormat],
        ["\u{00A0}".$raw, GenericInvalidReason::InvalidFormat],
        [substr($raw, 1)."\u{FF10}", GenericInvalidReason::InvalidFormat],
        [substr($raw, 1)."\u{0660}", GenericInvalidReason::InvalidFormat],
        [substr($raw, 1)."\u{06F0}", GenericInvalidReason::InvalidFormat],
        [str_repeat(' ', 129 - $width).$raw, InputRejection::TooLarge],
        [str_repeat('-', 129), InputRejection::TooLarge],
        ['(01)'.$raw, GenericInvalidReason::InvalidFormat],
        ['https://example.test/01/'.$raw, GenericInvalidReason::InvalidFormat],
    ];
    foreach ([8, 12, 13, 14, 11, 15] as $otherWidth) {
        if ($otherWidth !== $width) {
            $cases[] = [str_repeat('0', $otherWidth), GenericInvalidReason::InvalidLength];
        }
    }
    foreach ($cases as [$input, $reason]) {
        expect($class::check($input))->toBe($reason)->and($class::isValid($input))->toBeFalse()->and($class::tryParse($input))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new $class($input) : $class::parse($input);
                test()->fail('Malformed GTIN must throw its exact typed exception.');
            } catch (Throwable $error) {
                expect($error::class)->toBe($exceptionClass)->and($error->reason)->toBe($reason)
                    ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
                if (strlen($input) > 3) {
                    expect($error->getMessage())->not->toContain($input);
                }
            }
        }
    }
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('protects native GTIN validation and wrong-type traces with raw arguments enabled', function (int $width, string $class): void {
    requireGtinType($class);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-gtin-marker-734921';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            $reflection = new ReflectionMethod($class, $method);
            expect($reflection->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new $class([$marker]) : $class::$method([$marker]);
                test()->fail('Native GTIN refuses an array.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            $class::parse(' '.str_repeat('0', $width - 1).'1 ');
            test()->fail('A wrong GTIN check digit must throw.');
        } catch (Stdnum\InvalidNumberException $error) {
            expect((string) $error)->not->toContain(str_repeat('0', $width - 1).'1');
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
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('keeps malformed and unsupported text outside the shared GS1 arithmetic helper domain', function (): void {
    expect(class_exists(GtinChecksum::class))->toBeTrue();
    foreach (['', '0', '000000', '00000000', '0000000000', str_repeat('0', 14), '000000A', "000000\u{FF10}", '000 000', '-000000'] as $body) {
        expect(fn () => GtinChecksum::checkDigit($body))->toThrow(InvalidArgumentException::class);
    }
    foreach (['', '0', '0000000', '000000000', '00000000000', str_repeat('0', 15), '0000000A', "0000000\u{FF10}", '0000 0000', '(01)00000000'] as $raw) {
        expect(GtinChecksum::isValid($raw))->toBeFalse();
    }
});
