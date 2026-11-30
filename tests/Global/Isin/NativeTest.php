<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidIsinException;
use Stdnum\Global\Isin;
use Stdnum\Global\IsinFormat;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function requireIsinType(): void
{
    // This deliberately fails an assertion before production exists.
    expect(class_exists(Isin::class))->toBeTrue();
}

function isinNativeExpected(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['id'])->toBe('global.isin')
        ->and($data['synthetic_positives'])->toHaveCount(42)->and($data['controls'])->toHaveCount(10)
        ->and($data['approved_prefixes'])->toHaveCount(263)->and($data['unqualified_prefixes'])->toHaveCount(413)
        ->and($data['published_control_examples'])->toHaveCount(2);

    return $data;
}

it('provides the exact immutable canonical native ISIN API and a bounded mask', function (): void {
    requireIsinType();
    $raw = 'DE0001234565'; // Independently constructed, not an issued instrument claim.
    $number = new Isin($raw);
    expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)
        ->and($number->compact())->toBe($raw)->and((string) $number)->toBe($raw)
        ->and($number->jsonSerialize())->toBe($raw)->and(json_encode($number))->toBe('"'.$raw.'"')
        ->and($number->format())->toBe($raw)->and($number->format(IsinFormat::Raw))->toBe($raw)
        ->and($number->format(IsinFormat::Masked))->toBe('D**********5')
        ->and(Isin::parse($raw)->compact())->toBe($raw)->and(Isin::tryParse($raw)?->compact())->toBe($raw)
        ->and(Isin::isValid($raw))->toBeTrue()->and(Isin::check($raw))->toBeNull()
        ->and(Isin::corroboration())->toBe([Corroboration::Checksum]);
    $reflection = new ReflectionClass($number);
    expect($reflection->isReadOnly())->toBeTrue()->and($reflection->isFinal())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, IsinFormat::cases()))->toBe(['Raw', 'Masked']);
    foreach (['isIssued', 'isAssigned', 'isActive', 'isListed', 'isTradeable', 'status', 'issuer', 'issuerCountry', 'countryCode', 'securityType', 'exchange', 'owner', 'settlementSystem', 'lei', 'bic', 'ticker', 'verify'] as $method) {
        expect(method_exists($number, $method))->toBeFalse();
    }
});

it('matches the separately published Deutsche Boerse control illustrations', function (): void {
    requireIsinType();
    $examples = isinNativeExpected()['published_control_examples'];
    expect(array_column($examples, 'value'))->toBe(['DE000BAY0017', 'DE000ENAG999'])
        ->and(array_column($examples, 'weighted_body_sum'))->toBe([33, 51]);
    foreach ($examples as $row) {
        expect(Isin::parse($row['value'])->compact())->toBe($row['value']);
    }
});

it('accepts independently expanded numeric alphabetic and significant zero NSIN vectors', function (): void {
    requireIsinType();
    foreach (isinNativeExpected()['synthetic_positives'] as $row) {
        expect(Isin::check($row['value']))->toBeNull()->and(Isin::parse($row['value'])->compact())->toBe($row['value']);
    }
});

it('accepts every independently qualified national historical and special prefix', function (): void {
    requireIsinType();
    $fixture = isinNativeExpected();
    expect($fixture['prefix_policy']['national'])->toHaveCount(249)
        ->and($fixture['prefix_policy']['historical'])->toBe(['AN', 'CS', 'NQ', 'YU', 'ZR'])
        ->and($fixture['prefix_policy']['special'])->toBe(['EU', 'EZ', 'XA', 'XB', 'XC', 'XD', 'XK', 'XS', 'XT']);
    foreach ($fixture['approved_prefixes'] as $row) {
        expect(substr($row['value'], 0, 2))->toBe($row['prefix'])
            ->and(Isin::check($row['value']))->toBeNull();
    }
});

it('refuses the finite unqualified prefix complement despite independently correct controls', function (): void {
    requireIsinType();
    foreach (isinNativeExpected()['unqualified_prefixes'] as $row) {
        expect(Isin::check($row['value']))->toBe(GenericInvalidReason::InvalidComponent);
    }
});

it('covers all ten controls and rejects every different final decimal digit', function (): void {
    requireIsinType();
    foreach (isinNativeExpected()['controls'] as $digit => $row) {
        expect($row['control'])->toBe($digit)->and(substr($row['value'], -1))->toBe((string) $digit)
            ->and(Isin::check($row['value']))->toBeNull();
        foreach (range(0, 9) as $different) {
            if ($different !== $digit) {
                expect(Isin::check(substr($row['value'], 0, 11).$different))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
});

it('normalizes only ASCII lowercase and bounded outer ASCII whitespace', function (string $input): void {
    requireIsinType();
    expect(Isin::parse($input)->compact())->toBe('DE0001234565');
})->with([
    'ASCII lowercase' => ['de0001234565'],
    'six outer ASCII whitespace bytes' => [" \t\r\n\v\fde0001234565\f\v\n\r\t "],
    'exact original 128 bytes' => [str_repeat(' ', 116).'DE0001234565'],
]);

it('returns exact safe flat ISIN reasons and retains bounded original input', function (string $input, mixed $reason): void {
    requireIsinType();
    expect(Isin::check($input))->toBe($reason)->and(Isin::isValid($input))->toBeFalse()->and(Isin::tryParse($input))->toBeNull();
    foreach (['constructor', 'parse'] as $entry) {
        try {
            $entry === 'constructor' ? new Isin($input) : Isin::parse($input);
            test()->fail('Malformed ISIN must throw its typed exception.');
        } catch (InvalidIsinException $error) {
            expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($input))
                ->and($error->getPrevious())->toBeNull();
            if (strlen($input) > 3) {
                expect($error->getMessage())->not->toContain($input);
            }
        }
    }
})->with([
    'empty' => ['', GenericInvalidReason::InvalidFormat],
    'blank' => [" \t\r\n\v\f", GenericInvalidReason::InvalidFormat],
    'eleven' => ['DE000123456', GenericInvalidReason::InvalidLength],
    'thirteen' => ['DE00012345650', GenericInvalidReason::InvalidLength],
    'one' => ['D', GenericInvalidReason::InvalidLength],
    'eleven with punctuation is format first' => ['DE00012345-', GenericInvalidReason::InvalidFormat],
    'wrong control' => ['DE0001234566', GenericInvalidReason::InvalidChecksum],
    'lowercase wrong control original retained' => [' de0001234566 ', GenericInvalidReason::InvalidChecksum],
    'numeric first prefix character' => ['1E0001234565', GenericInvalidReason::InvalidFormat],
    'numeric second prefix character' => ['D10001234565', GenericInvalidReason::InvalidFormat],
    'alphabetic final character' => ['DE000123456A', GenericInvalidReason::InvalidFormat],
    'internal space' => ['DE000 1234565', GenericInvalidReason::InvalidFormat],
    'internal tab' => ["DE000\t1234565", GenericInvalidReason::InvalidFormat],
    'invented grouping' => ['DE00 0123 4565', GenericInvalidReason::InvalidFormat],
    'punctuation' => ['DE00012345-5', GenericInvalidReason::InvalidFormat],
    'NUL outer' => ["\0DE0001234565", GenericInvalidReason::InvalidFormat],
    'NBSP outer' => ["\u{00A0}DE0001234565", GenericInvalidReason::InvalidFormat],
    'fullwidth digit' => ["DE000123456\u{FF15}", GenericInvalidReason::InvalidFormat],
    'Cyrillic prefix' => ["D\u{0415}0001234565", GenericInvalidReason::InvalidFormat],
    'Unicode lowercase' => ["d\u{00E9}0001234565", GenericInvalidReason::InvalidFormat],
    'bound before trimming' => [str_repeat(' ', 117).'DE0001234565', InputRejection::TooLarge],
    'bound before grammar' => [str_repeat('-', 129), InputRejection::TooLarge],
]);

it('protects native ISIN and wrong-type traces with actual raw argument capture', function (): void {
    requireIsinType();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-isin-marker-734921';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            $reflection = new ReflectionMethod(Isin::class, $method);
            expect($reflection->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Isin([$marker]) : Isin::$method([$marker]);
                test()->fail('Native ISIN refuses an array.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Isin::class));
                expect($frames)->not->toBeEmpty()->and((string) $error)->not->toContain($marker);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Isin::parse('de0001234566');
            test()->fail('ISIN with a wrong control must throw.');
        } catch (InvalidIsinException $error) {
            expect((string) $error)->not->toContain('de0001234566');
            foreach ($error->getTrace() as $frame) {
                if (in_array($frame['class'] ?? '', [Isin::class, InvalidIsinException::class], true) && ($frame['function'] ?? '') !== '__construct') {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
