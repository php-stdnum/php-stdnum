<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DE\InvalidWknException;
use Stdnum\DE\Wkn;
use Stdnum\DE\WknFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function wknNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['identity'])->toBe('de.wkn');

    return $fixture;
}

beforeEach(function (): void {
    expect(class_exists(Wkn::class))->toBeTrue();
});

it('preserves exact WKN strings and exposes only raw or fully masked presentation', function (): void {
    $raw = 'PAG911';
    expect(Wkn::corroboration())->toBe([])->and(Wkn::check($raw))->toBeNull()->and(Wkn::isValid($raw))->toBeTrue();
    foreach ([new Wkn($raw), Wkn::parse($raw), Wkn::tryParse($raw)] as $number) {
        expect($number)->toBeInstanceOf(Wkn::class)->and($number->value)->toBe($raw)
            ->and($number->value())->toBe($raw)->and($number->compact())->toBe($raw)
            ->and((string) $number)->toBe($raw)->and($number->jsonSerialize())->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and($number->format())->toBe($raw)->and($number->format(WknFormat::Raw))->toBe($raw)
            ->and($number->format(WknFormat::Masked))->toBe('******');
    }
    $reflection = new ReflectionClass(Wkn::class);
    expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue()
        ->and(array_map(static fn (UnitEnum $case): string => $case->name, WknFormat::cases()))->toBe(['Raw', 'Masked'])
        ->and(method_exists(Wkn::class, 'toIsin'))->toBeFalse()
        ->and(method_exists(Wkn::class, 'getIssuer'))->toBeFalse()
        ->and(method_exists(Wkn::class, 'getCheckDigit'))->toBeFalse();
});

it('accepts the WKN authority published specimens without inferring their instruments', function (): void {
    $rows = wknNativeFixture()['official_examples'];
    expect($rows)->toBe(['PAG911', 'TUAG50', 'ENER6Y', 'LED400', 'BEAU7Y', 'RENK73', 'TKMS00']);
    foreach ($rows as $raw) {
        expect(Wkn::parse($raw)->compact())->toBe($raw)->and(Wkn::check($raw))->toBeNull();
    }
});

it('admits every source qualified WKN character at all six positions', function (): void {
    $rows = wknNativeFixture()['positions'];
    expect($rows)->toHaveCount(204);
    foreach ($rows as $row) {
        expect($row['value'][$row['position']])->toBe($row['character'])
            ->and(Wkn::check($row['value']))->toBeNull()->and(Wkn::parse($row['value'])->compact())->toBe($row['value']);
    }
});

it('retains historical numeric WKN zeros without inventing allocation range or checksum bans', function (): void {
    $rows = wknNativeFixture()['legacy'];
    expect($rows)->toHaveCount(12);
    foreach ($rows as $raw) {
        expect(Wkn::parse($raw)->value())->toBe($raw)->and(Wkn::tryParse($raw)?->compact())->toBe($raw);
    }
    // These differ at one final position; WKN has no check digit.
    foreach (str_split('0123456789ABCDEFGHJKLMNPQRSTUVWXYZ') as $terminal) {
        expect(Wkn::check('00000'.$terminal))->toBeNull();
    }
});

it('keeps local WKN grammar separate from current allocation and issuer prefix policies', function (): void {
    $rows = wknNativeFixture()['broad_lexical'];
    expect($rows)->toHaveCount(6);
    foreach ($rows as $raw) {
        expect(Wkn::parse($raw)->compact())->toBe($raw)->and(Wkn::check($raw))->toBeNull();
    }
});

it('rejects WKN I O lower case and non ASCII characters at every position', function (): void {
    foreach (range(0, 5) as $position) {
        foreach (array_merge(str_split('IOabcdefghijklmnopqrstuvwxyz'), ['Ä', 'Ö', 'Ü', 'ẞ', 'ß', '１', '١', '*', '-', '/', '.', ' ', "\t", "\n", "\0"]) as $character) {
            $raw = substr_replace('A01234', $character, $position, 1);
            expect(Wkn::check($raw))->toBe(GenericInvalidReason::InvalidFormat)
                ->and(Wkn::tryParse($raw))->toBeNull()->and(Wkn::isValid($raw))->toBeFalse();
        }
    }
});

it('keeps WKN fixed width and refuses unsourced normalization before safe typed errors', function (): void {
    $format = GenericInvalidReason::InvalidFormat;
    $length = GenericInvalidReason::InvalidLength;
    // WM excludes I/O from the alphabet; grammar rejection precedes width.
    $rows = [['', $format], ['I', $format], ['O', $format], ['IO', $format], ['I000000', $format], ['000000O', $format], ['PAG91', $length], ['PAG9112', $length], ['PAG911', null], ['000000', null]];
    foreach ([' PAG911', 'PAG911 ', "\tPAG911", "PAG911\n", 'PA G911', 'PAG-911', 'WKN:PAG911', 'DE000PAG9113', 'B1F3M59', 'BBG000B9XRY4', "PAG911\u{00A0}"] as $raw) {
        $rows[] = [$raw, preg_match('/\A[A-Z0-9]+\z/D', $raw) === 1 ? $length : $format];
    }
    foreach (range(1, 128) as $width) {
        if ($width !== 6) {
            $rows[] = [str_repeat('1', $width), $length];
        }
    }
    $rows[] = [str_repeat('1', 129), InputRejection::TooLarge];
    $rows[] = [str_repeat(' ', 129), InputRejection::TooLarge];
    foreach ($rows as [$raw, $reason]) {
        expect(Wkn::check($raw))->toBe($reason);
        if ($reason === null) {
            continue;
        }
        expect(Wkn::isValid($raw))->toBeFalse()->and(Wkn::tryParse($raw))->toBeNull();
        foreach (['constructor', 'parse'] as $entry) {
            try {
                $entry === 'constructor' ? new Wkn($raw) : Wkn::parse($raw);
                test()->fail('Invalid WKN must throw its typed exception.');
            } catch (InvalidWknException $error) {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($raw))
                    ->and($error->getPrevious())->toBeNull();
                if (strlen($raw) > 3) {
                    expect($error->getMessage())->not->toContain($raw);
                }
            }
        }
    }
});

it('protects WKN input and format arguments in actual PHP type error traces', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-wkn-826413';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Wkn::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Wkn([$marker]) : Wkn::$method([$marker]);
                test()->fail('WKN input must remain a typed string.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Wkn::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        try {
            Wkn::parse('PAG911')->format([$marker]);
            test()->fail('Mistyped WKN format must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Wkn::class));
            expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
