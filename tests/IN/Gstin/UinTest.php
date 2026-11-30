<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IN\Gstin;
use Stdnum\IN\Pan;
use Stdnum\Registry\UnsupportedIdentifiers;

it('classifies the published GST UIN and notified person country envelopes across input tolerance', function (): void {
    // CBIC MF-15: UIN AAA country and ONP IND illustration. Daman&Diu
    // slide78 independently labels ONP's own three positions CountrycodeCCC.
    foreach (['2217AAA00001UIN', '2226IND00001ONP', '2226AUS00001ONP', '9917USA00001UIN'] as $raw) {
        foreach ([$raw, strtolower($raw), ' '.$raw.' ', "\t\r\n\v\f".strtolower($raw)."\t\r\n\v\f"] as $input) {
            $entry = UnsupportedIdentifiers::classify(Gstin::class, $input);
            expect($entry)->not->toBeNull()->and($entry['id'])->toBe('in-gst-uin')
                ->and($entry['relatedType'])->toBe(Gstin::class)
                ->and(UnsupportedIdentifiers::classify(Pan::class, $input))->toBeNull();
        }
    }
});

it('does not attribute UIN identity from a suffix without its source qualified year country and serial shape', function (): void {
    foreach ([
        '', 'UIN', 'ONP', '22AAAAAAAAAAUIN', '22AAAAAAAAAAONP',
        '2A17AAA00001UIN', '221AAAA00001UIN', '2217A1A00001UIN', '2217AAA000A1UIN',
        '22A7IND00001ONP', '2217IN100001ONP', '2217IND000A1ONP',
        '2217AA00001UIN', '2217AAAA00001UIN', '2217AAA0001UIN', '2217AAA000001UIN',
        '2217AAA00001UI', '2217AAA00001UIN0', '2217AAA00001OIN', '2217AAA00001NFT',
        '27AAAPA0001A1Z0', '27AAAA00001A1D0', '0717USA12345NFT',
    ] as $input) {
        expect(UnsupportedIdentifiers::classify(Gstin::class, $input))->toBeNull();
    }
});

it('preserves UIN boundary syntax without erasing internal separators non ASCII or null bytes', function (): void {
    foreach ([
        '22 17AAA00001UIN', '2217AAA-00001-UIN', 'IN2217AAA00001UIN',
        "2217AAA00001UIN\0", "\0 2217AAA00001UIN", "\u{00A0}2217AAA00001UIN", "2217AAA00001UIN\u{200B}",
        '2217ÅAA00001UIN', '2217ＡAA00001UIN', '2217AAA٠0001UIN',
    ] as $input) {
        expect(UnsupportedIdentifiers::classify(Gstin::class, $input))->toBeNull();
    }
});

it('protects the UIN value when the public classifier receives a mistyped sensitive argument', function (): void {
    $previous = ini_set('zend.exception_ignore_args', '0');
    $marker = 'private-uin-example-918273';
    try {
        try {
            UnsupportedIdentifiers::classify(Gstin::class, [$marker]);
            test()->fail('UIN classifier input must remain a typed string.');
        } catch (TypeError $error) {
            expect((string) $error)->not->toContain($marker);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === UnsupportedIdentifiers::class));
            expect($frames)->not->toBeEmpty()->and($frames[0]['args'][1])->toBeInstanceOf(SensitiveParameterValue::class);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $previous);
    }
});
