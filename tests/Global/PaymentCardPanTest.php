<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidPaymentCardPanException;
use Stdnum\Global\PaymentCardPan;
use Stdnum\Global\PaymentCardPanFormat;
use Stdnum\InputRejection;

// Independent whole-code substitution-table oracle. It never calls production Luhn or PAN code.
// ISO/IEC 7812-1:2017 Annex B: double alternate payload digits from the right, sum decimal digits.
function paymentCardPanIndependentRemainder(string $value): int
{
    $substitution = '0246813579';
    $sum = 0;
    foreach (str_split(strrev($value)) as $index => $digit) {
        $sum += (int) ($index % 2 === 0 ? $digit : $substitution[(int) $digit]);
    }

    return $sum % 10;
}

function paymentCardPanIndependentComplete(string $body): string
{
    foreach (range(0, 9) as $control) {
        $value = $body.$control;
        if (paymentCardPanIndependentRemainder($value) === 0) {
            return $value;
        }
    }

    throw new LogicException('No decimal Luhn completion found.');
}

beforeEach(function (): void {
    expect(class_exists(PaymentCardPan::class))->toBeTrue();
});

it('matches independent published PAN and Luhn specimens without asserting a payment brand', function (): void {
    // Official Visa Acceptance testing guide: sandbox-only specimens and explicit invalid Luhn control.
    // https://developer.visaacceptance.com/hello-world/testing-guide.html (accessed 2026-11-11).
    // ISO2017 Annex B worked specimen, as reproduced by IMANOR in its national consultation draft.
    foreach (['49927398716', '6123451234567893', '4111111111111111', '5555555555554444', '378282246310005',
        '6011111111111117', '50339619890917', '586824160825533338', '6759560045005727054'] as $value) {
        expect(paymentCardPanIndependentRemainder($value))->toBe(0)
            ->and(PaymentCardPan::check($value))->toBeNull()
            ->and(PaymentCardPan::tryParse($value)?->compact())->toBe($value)
            ->and(PaymentCardPan::isValid($value))->toBeTrue();
    }
    expect(paymentCardPanIndependentRemainder('4111111111111112'))->not->toBe(0)
        ->and(PaymentCardPan::check('4111111111111112'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(PaymentCardPan::corroboration())->toBe([Corroboration::Checksum]);
});

it('uses the current ten through nineteen digit envelope and preserves every leading zero', function (): void {
    // ISO2017 §4.1 Figure1: IIN8 + individual account1..10 + control1, PAN10..19.
    // Zero bodies are synthetic structural vectors, never claimed assigned or usable.
    foreach (range(10, 19) as $length) {
        foreach ([str_repeat('0', $length), paymentCardPanIndependentComplete(str_repeat('0', $length - 2).'1')] as $value) {
            $pan = new PaymentCardPan($value);
            expect($pan->value())->toBe($value)->and($pan->compact())->toBe($value)
                ->and($pan->format(PaymentCardPanFormat::Raw))->toBe($value)
                ->and(strlen($pan->compact()))->toBe($length)
                ->and(PaymentCardPan::parse($value)->compact())->toBe($value);
            expect((new ReflectionClass($pan))->isFinal())->toBeTrue()
                ->and((new ReflectionClass($pan))->isReadOnly())->toBeTrue();
        }
    }
    foreach ([1, 7, 8, 9, 20, 21, 127, 128] as $length) {
        expect(PaymentCardPan::check(str_repeat('0', $length)))->toBe(GenericInvalidReason::InvalidLength);
    }
});

it('covers all ten controls and all nineteen current-domain positions independently', function (): void {
    $seen = [];
    foreach (range(0, 9) as $control) {
        // The sole nonzero payload digit is in an undoubled position of a ten-digit whole code.
        $value = str_repeat('0', 7).((10 - $control) % 10).'0'.$control;
        $seen[] = $value[9];
        expect(paymentCardPanIndependentRemainder($value))->toBe(0)
            ->and(PaymentCardPan::parse($value)->compact())->toBe($value);
    }
    expect(implode('', $seen))->toBe('0123456789');
    foreach (range(10, 19) as $length) {
        foreach (range(0, $length - 2) as $position) {
            foreach (range(0, 9) as $digit) {
                $body = str_repeat('0', $length - 1);
                $body[$position] = (string) $digit;
                $value = paymentCardPanIndependentComplete($body);
                expect(PaymentCardPan::check($value))->toBeNull();
                $bad = $value;
                $bad[$position] = (string) (($digit + 1) % 10);
                expect(paymentCardPanIndependentRemainder($bad))->not->toBe(0)
                    ->and(PaymentCardPan::check($bad))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
});

it('rejects each decimal substitution including the check position for odd and even lengths', function (): void {
    foreach (['0000000000', '00000000000', '4111111111111111', '6759560045005727054'] as $value) {
        foreach (range(0, strlen($value) - 1) as $position) {
            foreach (range(0, 9) as $digit) {
                if ($value[$position] === (string) $digit) {
                    continue;
                }
                $bad = $value;
                $bad[$position] = (string) $digit;
                expect(paymentCardPanIndependentRemainder($bad))->not->toBe(0)
                    ->and(PaymentCardPan::check($bad))->toBe(GenericInvalidReason::InvalidChecksum)
                    ->and(PaymentCardPan::tryParse($bad))->toBeNull()
                    ->and(PaymentCardPan::isValid($bad))->toBeFalse();
            }
        }
    }
});

it('accepts generic ISO numbering without inventing BIN allocation or payment scheme membership', function (): void {
    foreach (['00000000', '80000000', '89000000', '99999999', '12345678'] as $prefix) {
        $value = paymentCardPanIndependentComplete($prefix.'0');
        expect(PaymentCardPan::parse($value)->compact())->toBe($value);
    }
    // Six-digit IINs still occur: a sufficiently long legacy PAN remains structurally accepted.
    // ANSI sets no single migration date; no prefix-to-issuer inference is made here.
    expect(PaymentCardPan::isValid('4111111111111111'))->toBeTrue();
});

it('admits only canonical ASCII decimal input without separator stripping or Unicode conversion', function (): void {
    foreach (['', ' ', '4111 1111 1111 1111', '4111-1111-1111-1111', '4111.1111.1111.1111',
        '+4111111111111111', 'PAN4111111111111111', '411111111111111X', '4.111111111111111e15',
        '４１１１１１１１１１１１１１１１', '٤١١١١١١١١١١١١١١١',
        "4111111111111111\0", "\0".'4111111111111111', "41111111\n11111111",
        "41111111\t11111111", "41111111\u{00A0}11111111", "41111111\u{200B}11111111"] as $value) {
        expect(PaymentCardPan::check($value))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(PaymentCardPan::tryParse($value))->toBeNull();
    }
    foreach ([" ", "\t", "\n", "\r", "\v", "\f", "\u{00A0}", "\u{2003}", "\u{200B}", "\u{FEFF}"] as $padding) {
        expect(PaymentCardPan::check($padding.'4111111111111111'))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(PaymentCardPan::check('4111111111111111'.$padding))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('displays at most the last four digits through explicit masking and debug views', function (): void {
    foreach (range(10, 19) as $length) {
        $value = paymentCardPanIndependentComplete(str_repeat('1', $length - 1));
        $pan = PaymentCardPan::parse($value);
        $masked = str_repeat('*', $length - 4).substr($value, -4);
        expect($pan->format())->toBe($pan->compact())->and($pan->format(PaymentCardPanFormat::Masked))->toBe($masked)
            ->and((string) $pan)->toBe($pan->compact())->and($pan->jsonSerialize())->toBe($pan->compact())
            ->and(json_encode($pan))->toBe(json_encode($pan->compact(), JSON_THROW_ON_ERROR));
        ob_start();
        var_dump($pan);
        $debug = ob_get_clean();
        expect($debug)->not->toContain($value)->and(print_r($pan, true))->not->toContain($value)
            ->and(get_object_vars($pan))->not->toContain($value);
    }
});

it('roundtrips a PAN through native serialization', function (): void {
    $pan = PaymentCardPan::parse('4111111111111111');
    expect(unserialize(serialize($pan))->compact())->toBe('4111111111111111');
});

it('retains typed reasons while removing full malformed PAN from error payloads and diagnostics', function (): void {
    foreach ([['4111111111111112', GenericInvalidReason::InvalidChecksum],
        ['411111111', GenericInvalidReason::InvalidLength],
        ['4111111111111111X', GenericInvalidReason::InvalidFormat],
        [str_repeat('1', 4097), InputRejection::TooLarge]] as [$value, $reason]) {
        expect(PaymentCardPan::check($value))->toBe($reason);
        try {
            PaymentCardPan::parse($value);
            test()->fail('Malformed PAN must throw.');
        } catch (InvalidPaymentCardPanException $error) {
            expect($error->reason)->toBe($reason)->and($error->getMessage())->not->toContain($value)
                ->and($error->value)->not->toBe($value)->and(json_encode($error))->not->toContain($value)
                ->and(print_r($error, true))->not->toContain($value);
        }
    }
});

it('redacts actual wrongly typed public arguments even when exception arguments are enabled', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = '4111111111111111';
    try {
        foreach (['parse', 'tryParse', 'isValid', 'check'] as $method) {
            $parameter = (new ReflectionMethod(PaymentCardPan::class, $method))->getParameters()[0];
            expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                PaymentCardPan::$method([$marker]);
                test()->fail('Wrong PAN argument must throw.');
            } catch (TypeError $error) {
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === PaymentCardPan::class));
                expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class)
                    ->and((string) $error)->not->toContain($marker);
            }
        }
        expect((new ReflectionMethod(PaymentCardPan::class, '__construct'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
