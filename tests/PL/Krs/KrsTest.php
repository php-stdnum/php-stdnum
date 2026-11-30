<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\PL\InvalidKrsException;
use Stdnum\PL\Krs;
use Stdnum\PL\KrsFormat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('accepts the complete ten-digit court register field and distinguishes failure reasons', function (): void {
    expect(class_exists(Krs::class))->toBeTrue();
    foreach ((new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/pl-krs.json') as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Krs::check($row['input']))->toBe($reason)
            ->and(Krs::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Krs::tryParse(''))->toBeNull()
        ->and(Krs::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Krs::corroboration())->toBe([])
        ->and(is_subclass_of(Krs::class, Fakeable::class))->toBeTrue();
    expect(fn () => Krs::parse('1'))->toThrow(InvalidKrsException::class);
});

it('round trips public organisation numbers with every leading zero', function (): void {
    expect(class_exists(Krs::class))->toBeTrue();
    $value = '0000000001';
    foreach ([new Krs($value), Krs::parse($value), Krs::tryParse($value)] as $number) {
        expect($number)->toBeInstanceOf(Krs::class)->not->toBeInstanceOf(SensitiveIdentifier::class)
            ->and($number->value)->toBe($value)->and($number->value())->toBe($value)
            ->and($number->compact())->toBe($value)->and($number->format())->toBe($value)
            ->and($number->format(KrsFormat::Raw))->toBe($value)
            ->and($number->format(KrsFormat::Masked))->toBe('**********')
            ->and((string) $number)->toBe($value)->and($number->jsonSerialize())->toBe($value);
    }
});

it('places both seeded five-digit draws in order including zeros in either block', function (): void {
    // The independent commercial lexical reference draws the blocks separately.
    foreach ([0 => '2664200032', -42 => '0886323855', 2 => '7342532499', 42 => '6011044829'] as $seed => $expected) {
        expect(Krs::fake(seed: $seed)->compact())->toBe($expected);
    }
});
