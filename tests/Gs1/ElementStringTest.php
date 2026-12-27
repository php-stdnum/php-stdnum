<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Gs1\ElementString;
use Stdnum\Gs1\InvalidElementStringException;
use Stdnum\Gs1\Representation;
use Stdnum\Gs1\Validation;
use Stdnum\InputRejection;

require_once __DIR__.'/AcceptedMessage.php';

// Synthetic examples constructed from GS1 General Specifications 26.0 §§5.4.4.3,
// 7.8.3–7.8.6 and the 2026-01-27 Dictionary's rows for these exact AIs.
it('round trips ordered GS1 pairs through each explicit representation', function (): void {
    expect(class_exists(ElementString::class))->toBeTrue();
    $pairs = [['3102', '001234'], ['426', '250'], ['10', '0LOT'], ['10', '0LOT']];
    $gs = "\x1d";
    $body = '3102001234426250'.$gs.'100LOT'.$gs.'100LOT';
    $formats = [[Representation::Parenthesized, '(3102)001234(426)250(10)0LOT(10)0LOT'],
        [Representation::ElementString, $body], [Representation::Gs1128Scanner, ']C1'.$body]];
    $made = gs1AcceptedElements($pairs, Validation::Structural);
    foreach ($formats as [$from, $original]) {
        $read = gs1AcceptedParse($original, $from, Validation::Structural);
        expect($read->elements())->toBe($pairs);
        foreach ($formats as [$to, $expected]) {
            expect($read->encode($to))->toBe($expected)
                ->and($made->encode($to))->toBe($expected)
                ->and(gs1AcceptedParse($read->encode($to), $to, Validation::Structural)->elements())->toBe($pairs);
        }
    }
});

it('tolerates one separator after any complete field and emits only necessary ones', function (): void {
    $gs = "\x1d";
    foreach (['17271231'.$gs.'10A'.$gs, '1727123110A'.$gs, '17271231'.$gs.'10A', '1727123110A'] as $scan) {
        $read = gs1AcceptedParse(']C1'.$scan, Representation::Gs1128Scanner, Validation::Structural);
        expect($read->elements())->toBe([['17', '271231'], ['10', 'A']])
            ->and($read->encode(Representation::Gs1128Scanner))->toBe(']C11727123110A');
    }
    $read = gs1AcceptedParse('10LOT17271231', Representation::ElementString, Validation::Structural);
    expect($read->elements())->toBe([['10', 'LOT17271231']]);
    expect(gs1AcceptedParse('90A)B', Representation::ElementString, Validation::Structural)
        ->encode(Representation::Parenthesized))->toBe('(90)A)B');
    $raw = gs1AcceptedParse('90A(10)B', Representation::ElementString, Validation::Structural);
    expect($raw->elements())->toBe([['90', 'A(10)B']])
        ->and(fn () => $raw->encode(Representation::Parenthesized))->toThrow(InvalidElementStringException::class);
});

it('refuses incorrect prefixes controls malformed delimiters unknown AIs and malformed field boundaries', function (): void {
    $gs = "\x1d";
    foreach ([
        [Representation::Parenthesized, ['', '(10)', '10A', '(1)A', '(00123)A', '(0x)A', '(10A', '(10)A(9)B', '(19)ABC', '(10)A(X)', '(10)A'.$gs, '(10)A[B]', '(10)A'.chr(0)]],
        [Representation::ElementString, ['', $gs, $gs.'10A', '9', '19ABC', '(10)X', ']C110A', '17', '1727123', '1727123'.$gs, '17271231'.$gs.$gs, '10A'.$gs.$gs.'90B', '10'.$gs.'90A', '10A[GS]90B', '42625090B', '10A'.chr(30), "10A\n"]],
        [Representation::Gs1128Scanner, ['', ']C1', '10A', ']C010A', ']d210A', ']C1'.$gs.'10A', ']C110A'.$gs.$gs, ']C1(10)A', ']C110A[GS]90B']],
    ] as [$format, $malformed]) {
        foreach ($malformed as $input) {
            expect(fn () => ElementString::parse($input, $format, Validation::Structural))->toThrow(InvalidElementStringException::class);
        }
    }
});

it('counts the scanner data including separators and enforces the generic resource budget on each representation', function (): void {
    $gs = "\x1d";
    $max = '91'.str_repeat('A', 40).$gs.'92XYZ';
    expect(strlen($max))->toBe(48);
    $parsed = gs1AcceptedParse(']C1'.$max, Representation::Gs1128Scanner, Validation::Structural);
    expect($parsed->encode(Representation::Gs1128Scanner))->toBe(']C1'.$max);
    $larger = gs1AcceptedParse($max.'A', Representation::ElementString, Validation::Structural);
    foreach ([fn () => ElementString::parse(']C1'.$max.'A', Representation::Gs1128Scanner, Validation::Structural), fn () => $larger->encode(Representation::Gs1128Scanner)] as $call) {
        try {
            $call();
            test()->fail('Expected scanner length rejection.');
        } catch (InvalidElementStringException $e) {
            expect($e->reason)->toBe(GenericInvalidReason::InvalidLength);
        }
    }
    $atBudget = '91'.str_repeat('A', 90).$gs.'92'.str_repeat('B', 33);
    expect(strlen($atBudget))->toBe(128);
    $accepted = gs1AcceptedParse($atBudget, Representation::ElementString, Validation::Structural);
    expect($accepted->encode(Representation::ElementString))->toBe($atBudget);
    foreach ([fn () => ElementString::parse($atBudget.'B', Representation::ElementString, Validation::Structural),
        fn () => $accepted->encode(Representation::Parenthesized),
        fn () => ElementString::fromElements([['91', str_repeat('A', 90)], ['92', str_repeat('B', 34)]], Validation::Structural),
        fn () => ElementString::fromElements(array_fill(0, 1000, null), Validation::Structural)] as $call) {
        try {
            $call();
            test()->fail('Expected resource refusal.');
        } catch (InvalidElementStringException $e) {
            expect($e->reason)->toBe(InputRejection::TooLarge);
        }
    }
});

it('validates structured input including shape and snapshots references before encoding', function (): void {
    foreach ([[], ['10' => 'Lot'], [['10']], [['10', '']], [['10', 123]], [[10, '0LOT']], [['10', '0LOT', 'extra']],
        [[0 => '10', 2 => 'X']], [['A1', 'X']], [['91', str_repeat('A', 91)]], [['01', "0000000000000\n"]], ['string']] as $invalid) {
        expect(fn () => ElementString::fromElements($invalid, Validation::Structural))->toThrow(InvalidElementStringException::class);
    }
    $text = '0LOT';
    $ai = '10';
    $pair = [&$ai, &$text];
    $message = gs1AcceptedElements([&$pair], Validation::Structural);
    $text = 'MODIFIED';
    $ai = '91';
    $pair = ['92', 'AFTER'];
    $copy = $message->elements();
    $copy[0][1] = 'EDITED';
    expect($message->elements())->toBe([['10', '0LOT']]);
});

it('protects GS1 messages in implicit surfaces and malformed-input exception arguments', function (): void {
    $marker = 'SYNTHETIC-LOT';
    $message = gs1AcceptedElements([['90', $marker]], Validation::Structural);
    ob_start();
    var_dump($message);
    $debug = ob_get_clean();
    expect($debug)->toContain('[REDACTED]')->not->toContain($marker)
        ->and(print_r($message, true))->not->toContain($marker)
        ->and(var_export($message, true))->not->toContain($marker)
        ->and(json_encode($message, JSON_THROW_ON_ERROR))->toBe('{}')
        ->and(print_r((array) $message, true))->not->toContain($marker)
        ->and(fn () => (string) $message)->toThrow(Error::class);
    foreach ([fn () => serialize($message), fn () => $message->__unserialize([$marker])] as $refused) {
        try {
            $refused();
            test()->fail('Expected native serialization to stay disabled in both directions.');
        } catch (LogicException $e) {
            expect($e->getMessage())->not->toContain($marker);
        }
    }
    $previous = ini_set('zend.exception_ignore_args', '0');
    try {
        try {
            ElementString::parse('(01)'.$marker, Representation::Parenthesized, Validation::Qualified);
            test()->fail('Expected a redacted rejection.');
        } catch (InvalidElementStringException $e) {
            expect($e->getMessage())->not->toContain($marker)->and($e->getPrevious())->toBeNull();
            foreach ($e->getTrace() as $frame) {
                if (str_starts_with($frame['class'] ?? '', 'Stdnum\\')) {
                    expect(print_r($frame['args'], true))->not->toContain($marker);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', (string) $previous);
    }
});

// Each valid boundary explicitly requires acceptance as well as the resulting field data.
it('accepts exact terminal widths and all three AI prefix sizes at the raw boundaries', function (): void {
    foreach ([
        ['17271231', [['17', '271231']]],
        ['426250', [['426', '250']]],
        ['3101000007', [['3101', '000007']]],
        ['91A', [['91', 'A']]],
        ['1727123191'.str_repeat('A', 90)."\x1d92".str_repeat('B', 25), [['17', '271231'], ['91', str_repeat('A', 90)], ['92', str_repeat('B', 25)]]],
    ] as [$wire, $pairs]) {
        foreach ([Representation::ElementString, Representation::Parenthesized] as $representation) {
            $input = $wire;
            if ($representation === Representation::Parenthesized) {
                $input = implode('', array_map(static fn (array $pair): string => '('.$pair[0].')'.$pair[1], $pairs));
                if (strlen($input) > 128) {
                    continue;
                }
            }
            try {
                $result = ElementString::parse($input, $representation, Validation::Structural);
                $roundTrip = $result->encode($representation);
            } catch (InvalidElementStringException $error) {
                test()->fail('A qualified terminal field was refused: '.$error::class);
            }
            expect($result->elements())->toBe($pairs)->and($roundTrip)->toBe($input);
        }
    }
});

it('distinguishes resource refusal from malformed pairs and a semantic conflict', function (): void {
    foreach ([
        [array_fill(0, 42, null), GenericInvalidReason::InvalidFormat],
        [array_fill(0, 43, null), InputRejection::TooLarge],
        [[[1 => 'X', 0 => '90']], GenericInvalidReason::InvalidFormat],
        [[['90', 'A'], ['90', 'B']], GenericInvalidReason::InvalidComponent],
    ] as [$input, $expected]) {
        try {
            ElementString::fromElements($input, Validation::Qualified);
            test()->fail('Expected a typed GS1 refusal.');
        } catch (InvalidElementStringException $e) {
            expect($e->reason)->toBe($expected);
        }
    }
});
