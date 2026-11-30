<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Postal\PostalFormat;

// The individual identifier references identify the operator examples and the boundaries of each system.
// Faker anchors were computed with an independent unsigned 32-bit mulberry32 implementation.
dataset('Asian postal codes', [
    'cn.postal_code' => [Stdnum\CN\PostalCode::class, '010098', '010098', ['100808', '027212', '100191'], ['01009', '0010098'], ['01 0098', 'CN-010098'], ['266429', '601103', '088630', '982774']],
    'kr.postal_code' => [Stdnum\KR\PostalCode::class, '06043', '06043', ['30114', '06129', '06028'], ['0604', '110110'], ['110-110', '06 043'], ['03131', '05808', '01709', '08862']],
    'tw.zip_code' => [Stdnum\TW\ZipCode::class, '106409', '106-409', ['115000', '408770', '408-770'], ['106', '10640'], ['106+409', '106 409', '10-6409', '106--409'], ['339786', '640993', '179767', '984496']],
    'sg.postal_code' => [Stdnum\SG\PostalCode::class, '408600', '408600', ['918141', '546080', '308215'], ['4086', '0408600'], ['S(408600)', '408 600'], ['266429', '601103', '088630', '982774']],
    'my.poskod' => [Stdnum\MY\Poskod::class, '01000', '01000', ['50670', '88990', '91207'], ['1000', '001000'], ['MY-01000', '01 000'], ['26642', '60110', '08863', '98277']],
    'il.mikud' => [Stdnum\IL\Mikud::class, '7178437', '7178437', ['9414219'], ['94142', '717843700'], ['71-78437', 'IL-7178437'], ['2664292', '6011037', '0886306', '9827743']],
    'sa.postal_code' => [Stdnum\SA\PostalCode::class, '12643', '12643', ['13337', '11564', '21454'], ['2121', '126432121'], ['12643-2121', 'RAGI2929'], ['31314', '58088', '17090', '88621']],
]);

it('parses national postal specimens and round-trips their official presentation', function (string $class, string $raw, string $display, array $valid): void {
    expect(class_exists($class))->toBeTrue();
    foreach ([$raw, $display] as $input) {
        expect($class::check($input))->toBeNull();
        $code = $class::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($display)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and((string) $code)->toBe($raw)
            ->and(json_encode($code, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and($class::corroboration())->toBe([]);
    }
    foreach ($valid as $input) {
        expect($class::isValid($input))->toBeTrue();
    }
})->with('Asian postal codes');

it('distinguishes foreign alphabets, wrong widths and extra address components', function (string $class, string $raw, string $display, array $valid, array $badLengths, array $badFormats): void {
    expect(class_exists($class))->toBeTrue();
    foreach ($badLengths as $input) {
        expect($class::check($input))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach ([...$badFormats, '', ' '.$raw, $raw."\n", '０'.substr($raw, 1), $raw."\0"] as $input) {
        expect($class::check($input))->toBe(GenericInvalidReason::InvalidFormat)
            ->and($class::tryParse($input))->toBeNull();
        $parts = explode('\\', $class);
        $exception = $parts[0].'\\'.$parts[1].'\\Invalid'.$parts[2].'Exception';
        try {
            $class::parse($input);
            $this->fail('A malformed postal input was accepted.');
        } catch (InvalidNumberException $failure) {
            expect($failure::class)->toBe($exception)
                ->and($failure->reason)->toBe(GenericInvalidReason::InvalidFormat)
                ->and($failure->value)->toBe($input);
        }
    }
    expect($class::check(str_repeat('9', 129)))->toBe(InputRejection::TooLarge);
})->with('Asian postal codes');

it('reproduces the country generation domain and seed anchors across clocks', function (string $class, string $raw, string $display, array $valid, array $badLengths, array $badFormats, array $anchors): void {
    expect(class_exists($class))->toBeTrue();
    foreach (array_combine([0, 42, -42, 362], $anchors) as $seed => $expected) {
        expect(fn () => $class::fake(seed: $seed))->not->toThrow(InvalidNumberException::class);
        expect($class::fake(seed: $seed)->compact())->toBe($expected)
            ->and($class::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and($class::isValid($expected))->toBeTrue();
    }
})->with('Asian postal codes');
