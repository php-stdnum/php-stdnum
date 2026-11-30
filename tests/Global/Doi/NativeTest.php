<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Doi;
use Stdnum\Global\DoiFormat;
use Stdnum\Global\InvalidDoiException;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

function requireDoiNative(): void
{
    expect(class_exists(Doi::class))->toBeTrue('The sourced DOI implementation must exist.');
}

function doiNativeRows(): array
{
    return json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR)['rows'];
}

it('preserves sourced DOI canonical values with ASCII equivalence and exact prefix suffix extraction', function (): void {
    requireDoiNative();
    expect(doiNativeRows())->toHaveCount(53);
    foreach (doiNativeRows() as $row) {
        $number = Doi::parse($row['input']);
        expect($number->value)->toBe($row['canonical'])->and($number->value())->toBe($row['canonical'])
            ->and($number->compact())->toBe($row['canonical'])->and((string) $number)->toBe($row['canonical'])
            ->and($number->jsonSerialize())->toBe($row['canonical'])
            ->and(json_encode($number, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->toBe(json_encode($row['canonical'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            ->and($number->getPrefix())->toBe($row['prefix'])->and($number->getSuffix())->toBe($row['suffix'])
            ->and($number->format())->toBe($row['canonical'])->and($number->format(DoiFormat::Raw))->toBe($row['canonical'])
            ->and($number->format(DoiFormat::Uri))->toBe($row['uri'])
            ->and($number->format(DoiFormat::Masked))->toBe(str_repeat('*', strlen($row['canonical'])))
            ->and(Doi::check($row['input']))->toBeNull()->and(Doi::isValid($row['input']))->toBeTrue()
            ->and(Doi::tryParse($row['input'])?->compact())->toBe($row['canonical']);
    }
    expect(Doi::corroboration())->toBe([])->and(array_column(DoiFormat::cases(), 'name'))->toBe(['Raw', 'Masked', 'Uri'])
        ->and((new ReflectionClass(Doi::class))->isFinal())->toBeTrue()->and((new ReflectionClass(Doi::class))->isReadOnly())->toBeTrue();
});

it('distinguishes Unicode code point sequences without normalization or Unicode case folding', function (): void {
    requireDoiNative();
    foreach ([['10.1/A', '10.1/a'], ['10.1/K', '10.1/k'], ['10.1/Á', '10.1/á'], ['10.1/Σ', '10.1/σ'],
        ['10.1/ß', '10.1/ss'], ['10.1/é', "10.1/e\u{0301}"], ['10.1/Å', '10.1/Å'], ['10.1/Å', "10.1/A\u{030A}"],
        ['10.1/İ', '10.1/i'], ['10.1/Ａ', '10.1/a']] as $index => [$left, $right]) {
        $a = Doi::parse($left)->compact();
        $b = Doi::parse($right)->compact();
        expect($a === $b)->toBe($index === 0);
    }
});

it('treats significant spaces and suffix punctuation as identifier content without trimming or truncation', function (): void {
    requireDoiNative();
    foreach ([' ', ' a', 'a ', ' a ', 'a/b', 'a#fragment', 'a?query', 'a.', '(a)', '<a>', '%2F', '%00', '%', '\\', '+', ',', '/', '..'] as $suffix) {
        $number = new Doi('10.1/'.$suffix);
        $expected = strtr($suffix, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
        expect($number->getSuffix())->toBe($expected)->and($number->value())->toBe('10.1/'.$expected)
            ->and(Doi::parse($number->format(DoiFormat::Uri))->compact())->toBe($number->compact());
    }
    foreach ([" 10.1/a", "\t10.1/a", "\n10.1/a", "10.1/a\t", "10.1/a\n", "10.1/a\r", "10.1/a\v", "10.1/a\f"] as $input) {
        expect(Doi::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('parses exact percent encoded DOI proxy URLs once and preserves literal percent plus slash and UTF8', function (): void {
    requireDoiNative();
    foreach (doiNativeRows() as $row) {
        expect(Doi::parse($row['uri'])->compact())->toBe($row['canonical'])
            ->and(Doi::parse($row['uri'])->format(DoiFormat::Uri))->toBe($row['uri']);
    }
    foreach ([['https://doi.org/10.1/%61', '10.1/a'], ['https://doi.org/10.1/%41', '10.1/a'],
        ['https://doi.org/10.1/%252F', '10.1/%2f'], ['https://doi.org/10.1/%2500', '10.1/%00'],
        ['https://doi.org/10.1/a%2fb', '10.1/a/b'], ['https://doi.org/10.1/a+b', '10.1/a+b'],
        ['https://doi.org/10.1/%C3%A9', '10.1/é'], ['https://doi.org/10.1/e%CC%81', "10.1/e\u{0301}"],
        ['https://doi.org/10.1/%2E%2E', '10.1/..']] as [$input, $expected]) {
        expect(Doi::parse($input)->compact())->toBe($expected);
    }
    expect(Doi::parse('10.1/%2F')->compact())->toBe('10.1/%2f')
        ->and(Doi::parse('10.1/%2F')->format(DoiFormat::Uri))->toBe('https://doi.org/10.1/%252f');
});

it('rejects unsafe ambiguous malformed and unsupported DOI representations without networking', function (): void {
    requireDoiNative();
    foreach (['http://doi.org/10.1/a', 'HTTPS://doi.org/10.1/a', 'https://DOI.ORG/10.1/a', 'https://dx.doi.org/10.1/a',
        'https://doi.org:443/10.1/a', 'https://user@doi.org/10.1/a', 'https://doi.org@evil.example/10.1/a',
        'https://doi.org.evil.example/10.1/a', 'https://doi.org./10.1/a', 'https://evil.example/10.1/a',
        'https://www.doi.org/10.1/a', 'https://doi.org//10.1/a', 'https://doi.org/./10.1/a',
        'https://doi.org/10.1/a/b', 'https://doi.org/10.1/a#fragment', 'https://doi.org/10.1/a?query',
        'https://doi.org/10.1/a b', 'https://doi.org/10.1/é', 'https://doi.org/10.1/a,b',
        'https://doi.org/10.1/a%', 'https://doi.org/10.1/a%2', 'https://doi.org/10.1/a%GG',
        'https://doi.org/10.1/%00', 'https://doi.org/10.1/%09', 'https://doi.org/10.1/%0A',
        'https://doi.org/10.1/%7F', 'https://doi.org/10.1/%C0%AF', 'https://doi.org/10.1/%E0%80%AF',
        'https://doi.org/10.1/%ED%A0%80', 'https://doi.org/10.1/%F4%90%80%80', 'https://doi.org/10.1/%EF%BB%BF',
        'https://doi.org/10.1/%E2%80%A8', 'https://doi.org/10.1/%E2%80%A9', 'https://doi.org/10.1/%E2%80%8D',
        'https://doi.org/10%2E1/a', 'https://doi.org/10.1%2Fa', 'https://doi.org/10.1/a\\b',
        'doi:10.1/a', 'DOI:10.1/a', 'urn:doi:10.1/a', 'doi.org/10.1/a', '//doi.org/10.1/a',
        'https://doi.org/10.1/', 'https://doi.org/10.1', 'https://doi.org/abc'] as $input) {
        expect(Doi::check($input))->toBe(GenericInvalidReason::InvalidFormat)->and(Doi::tryParse($input))->toBeNull();
    }
});

it('supports unbounded standard prefix grammar within the existing implementation safety limit', function (): void {
    requireDoiNative();
    foreach (['', '/', 'x', '10/x', '10./x', '.1/x', '10..1/x', '10.1./x', '10.a/x', '10.1a/x', '10,1/x',
        '10.1', '10.1/', '10.١/x', '١٠.1/x', '１０.1/x', '10．1/x', '10.1／x', '10.1/x' . "\u{0000}",
        "10.1/\u{00AD}", "10.1/\u{200B}", "10.1/\u{200D}", "10.1/\u{2028}", "10.1/\u{2029}",
        "10.1/\u{E000}", "10.1/\u{FDD0}", "10.1/\u{10FFFF}", "10.1/\x80", "10.1/\xC0\xAF", "10.1/\xED\xA0\x80"] as $input) {
        expect(Doi::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach ([str_repeat('9', 124).'.1/x', '10.'.str_repeat('9', 123).'/x', '10.1/'.str_repeat('a', 123)] as $input) {
        expect(strlen($input))->toBe(128)->and(Doi::parse($input)->compact())->toBe($input);
    }
    foreach ([str_repeat('9', 125).'.1/x', '10.1/'.str_repeat('a', 124), str_repeat(' ', 129), 'https://doi.org/10.1/'.str_repeat('a', 109)] as $input) {
        expect(strlen($input))->toBeGreaterThan(128)->and(Doi::check($input))->toBe(InputRejection::TooLarge);
    }
    foreach (range(0, 31) as $point) {
        expect(Doi::check('10.1/a'.chr($point).'b'))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (range(127, 159) as $point) {
        $bytes = $point === 127 ? chr($point) : chr(0xC2).chr($point);
        expect(Doi::check('10.1/a'.$bytes.'b'))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('retains exact DOI typed reasons original input labels and safe actual exception traces', function (): void {
    requireDoiNative();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-doi-trace-907312';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
            expect((new ReflectionMethod(Doi::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            try {
                $method === '__construct' ? new Doi([$marker]) : Doi::$method([$marker]);
                test()->fail('Wrong DOI input type must throw.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Doi::class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        foreach (['10.1/a#bad' . "\n", 'https://doi.org/10.1/'.$marker.'%00', str_repeat('a', 129)] as $input) {
            foreach (['construct', 'parse'] as $entry) {
                $error = null;
                try {
                    $entry === 'construct' ? new Doi($input) : Doi::parse($input);
                } catch (Throwable $caught) {
                    $error = $caught;
                }
                expect($error)->toBeInstanceOf(InvalidDoiException::class)->and($error->value)->toBe(Redact::label($input))
                    ->and($error->reason)->toBe(strlen($input) > 128 ? InputRejection::TooLarge : GenericInvalidReason::InvalidFormat)
                    ->and($error->getPrevious())->toBeNull()->and((string) $error)->not->toContain($input)->not->toContain($marker);
                foreach ($error->getTrace() as $frame) {
                    if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && ($frame['args'] ?? []) !== []) {
                        expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
        }
        try {
            Doi::parse('10.1/a')->format([$marker]);
            test()->fail('Wrong DOI format type must throw.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
    foreach (['isAssigned', 'isRegistered', 'exists', 'resolve', 'getOwner', 'getRegistrant', 'getStatus'] as $method) {
        expect(method_exists(Doi::class, $method))->toBeFalse();
    }
});
