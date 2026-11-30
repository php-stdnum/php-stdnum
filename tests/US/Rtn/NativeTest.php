<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;
use Stdnum\US\InvalidRtnException;
use Stdnum\US\Rtn;
use Stdnum\US\RtnFormat;
use Stdnum\US\RtnSeries;

function rtnNativeFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['identity'])->toBe('us.rtn');

    return $data;
}

beforeEach(function (): void {
    expect(class_exists(Rtn::class))->toBeTrue();
});

it('preserves published nine digit ABA specimens and their textual fields', function (): void {
    $rows = rtnNativeFixture()['official_examples'];
    expect($rows)->toHaveCount(11)->and(Rtn::corroboration())->toBe([Corroboration::Checksum])
        ->and(is_subclass_of(Rtn::class, SemanticExtractor::class))->toBeTrue();
    foreach ($rows as $row) {
        $raw = $row['value'];
        expect(Rtn::check($raw))->toBeNull()->and(Rtn::isValid($raw))->toBeTrue();
        foreach ([new Rtn($raw), Rtn::parse($raw), Rtn::tryParse($raw)] as $number) {
            expect($number)->toBeInstanceOf(Rtn::class)->and($number->value)->toBe($raw)
                ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
                ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
                ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($raw, JSON_THROW_ON_ERROR))
                ->and($number->getBody())->toBe(substr($raw, 0, 8))->and($number->getPrefix())->toBe(substr($raw, 0, 2))
                ->and($number->getFederalReserveRoutingSymbol())->toBe(substr($raw, 0, 4))
                ->and($number->getInstitutionIdentifier())->toBe(substr($raw, 4, 4))
                ->and($number->getCheckDigit())->toBe(substr($raw, 8))
                ->and($number->format())->toBe($raw)->and($number->format(RtnFormat::Raw))->toBe($raw)
                ->and($number->format(RtnFormat::Masked))->toBe('*********');
        }
    }
});

it('qualifies every ABA prefix boundary without inventing allocation restrictions', function (): void {
    $rows = rtnNativeFixture()['prefixes'];
    expect($rows)->toHaveCount(300)->and(RtnSeries::cases())->toHaveCount(5);
    $counts = [];
    foreach ($rows as $row) {
        expect(Rtn::check($row['value']))->toBe($row['valid'] ? null : GenericInvalidReason::InvalidComponent)
            ->and(Rtn::isValid($row['value']))->toBe($row['valid']);
        if ($row['valid']) {
            $number = Rtn::parse($row['value']);
            expect($number->getPrefix())->toBe($row['prefix'])->and($number->getSeries()->name)->toBe($row['series']);
            $counts[$row['series']] = ($counts[$row['series']] ?? 0) + 1;
        }
    }
    expect($counts)->toBe(['Government' => 3, 'Regular' => 36, 'Thrift' => 36, 'ElectronicTransaction' => 36, 'TravelersCheck' => 3]);
});

it('checks all ten possible controls against independent positional equations', function (): void {
    $fixture = rtnNativeFixture();
    expect($fixture['controls'])->toHaveCount(10)->and($fixture['positional'])->toHaveCount(60);
    $controls = [];
    foreach (array_merge($fixture['controls'], $fixture['positional'], $fixture['leading_zero']) as $raw) {
        expect(Rtn::parse($raw)->value())->toBe($raw);
        foreach (range(0, 9) as $check) {
            $value = substr($raw, 0, 8).$check;
            expect(Rtn::check($value))->toBe((string) $check === $raw[8] ? null : GenericInvalidReason::InvalidChecksum);
        }
        $controls[$raw[8]] = true;
    }
    ksort($controls);
    expect(array_keys($controls))->toBe(range(0, 9));
});

it('rejects all single digit changes that retain an allowed prefix', function (): void {
    foreach (['076401251', '000000518', '211234568', '800000019'] as $raw) {
        // 211234568 is a synthetic arithmetic anchor, not an issued-number claim.
        expect(Rtn::isValid($raw))->toBeTrue();
        for ($position = 0; $position < 9; $position++) {
            foreach (range(0, 9) as $digit) {
                if ((string) $digit === $raw[$position]) {
                    continue;
                }
                $mutated = substr_replace($raw, (string) $digit, $position, 1);
                expect(Rtn::isValid($mutated))->toBeFalse();
                if ($position > 1) {
                    expect(Rtn::check($mutated))->toBe(GenericInvalidReason::InvalidChecksum);
                }
            }
        }
    }
});

it('rejects non ASCII and non canonical routing text with safe typed reasons', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    foreach ([
        ['', $format], [' ', $format], ['0', $length], ['07640125', $length], ['0076401251', $length],
        [' 076401251', $format], ['076401251 ', $format], ["\t076401251", $format], ["076401251\n", $format],
        ['0764 0125 1', $format], ['0764-0125-1', $format], ['0764/0125/1', $format], ['US076401251', $format],
        ['０76401251', $format], ['٠76401251', $format], ['0764A1251', $format], ['+076401251', $format],
        ["07640125\0", $format], ["07640125\u{00A0}", $format], [str_repeat('0', 128), $length],
        [str_repeat('0', 129), InputRejection::TooLarge], [str_repeat(' ', 129), InputRejection::TooLarge],
        ['076401252', GenericInvalidReason::InvalidChecksum], ['130000000', GenericInvalidReason::InvalidComponent],
    ] as [$input, $reason]) {
        expect(Rtn::check($input))->toBe($reason)->and(Rtn::isValid($input))->toBeFalse()->and(Rtn::tryParse($input))->toBeNull();
        foreach (['construct', 'parse'] as $entry) {
            $error = null;
            try {
                $entry === 'construct' ? new Rtn($input) : Rtn::parse($input);
            } catch (Throwable $caught) {
                $error = $caught;
            }
            expect($error)->toBeInstanceOf(InvalidRtnException::class)->and($error->reason)->toBe($reason)
                ->and($error->value)->toBe(Redact::label($input))->and($error->getPrevious())->toBeNull();
        }
    }
});

it('protects routing strings and formats even before typed method entry', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-rtn-input-184937';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Rtn::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Rtn([$marker]) : Rtn::$method([$marker]);
                test()->fail('Routing text must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Rtn::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Rtn::parse('076401251')->format([$marker]);
            test()->fail('Wrong routing format type must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Rtn::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
