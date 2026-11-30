<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MissingResourceException;
use Stdnum\US\Internal\Naics2022Catalog;
use Stdnum\US\InvalidNaics2022Exception;
use Stdnum\US\Naics2022;
use Stdnum\US\NaicsFormat;

it('reads US national industry codes and their 2022 Census titles', function (): void {
    expect(class_exists(Naics2022::class))->toBeTrue();
    // Census national list, jurisdiction-specific statistical structure and 2022 revisions (US NAICS 2022 national industries).
    foreach (['111110' => 'Soybean Farming', '212220' => 'Gold Ore and Silver Ore Mining',
        '441222' => 'Boat Dealers', '928120' => 'International Affairs'] as $code => $title) {
        $input = (string) $code;
        // A complete installation can resolve a published code and its published title independently.
        $probe = fn () => Naics2022::check($input);
        expect($probe)->not->toThrow(MissingResourceException::class);
        expect($probe)->not->toThrow(TypeError::class);
        expect($probe())->toBeNull();
        $industry = Naics2022::parse($input);
        $heading = fn () => $industry->label();
        expect($heading)->not->toThrow(MissingResourceException::class);
        expect($heading)->not->toThrow(TypeError::class);
        expect($industry)->toBeInstanceOf(SemanticExtractor::class)
            ->and($industry->label())->toBe($title)->and($industry->value)->toBe($input)
            ->and($industry->value())->toBe($input)->and($industry->compact())->toBe($input)
            ->and($industry->format())->toBe($input)->and($industry->format(NaicsFormat::Raw))->toBe($input)
            ->and($industry->format(NaicsFormat::Masked))->toBe('******')
            ->and((string) $industry)->toBe($input)->and(json_encode($industry))->toBe('"'.$input.'"')
            ->and(Naics2022::tryParse($input)?->value())->toBe($input)
            ->and(Naics2022::isValid($input))->toBeTrue();
    }
    expect(Naics2022::corroboration())->toBe([Corroboration::RegionTable]);
});

it('distinguishes invalid notation, hierarchy levels, obsolete US codes and unlisted national industries', function (): void {
    expect(class_exists(Naics2022::class))->toBeTrue();
    foreach ([
        [str_repeat('1', 129), InputRejection::TooLarge], [str_repeat('1', 128), GenericInvalidReason::InvalidLength],
        ['', GenericInvalidReason::InvalidFormat], [' 441222', GenericInvalidReason::InvalidFormat],
        ['441222 '.chr(0), GenericInvalidReason::InvalidFormat], ["441222\n", GenericInvalidReason::InvalidFormat],
        ['44122A', GenericInvalidReason::InvalidFormat], ['４４１２２２', GenericInvalidReason::InvalidFormat],
        ['44-45', GenericInvalidReason::InvalidFormat], ['44.1222', GenericInvalidReason::InvalidFormat],
        ['44', GenericInvalidReason::InvalidLength], ['441', GenericInvalidReason::InvalidLength],
        ['4412', GenericInvalidReason::InvalidLength], ['44122', GenericInvalidReason::InvalidLength],
        ['4412220', GenericInvalidReason::InvalidLength], ['44122200', GenericInvalidReason::InvalidLength],
        ['000000', GenericInvalidReason::InvalidComponent], ['111111', GenericInvalidReason::InvalidComponent],
        ['111190', GenericInvalidReason::InvalidComponent], ['212221', GenericInvalidReason::InvalidComponent],
        ['212222', GenericInvalidReason::InvalidComponent], ['999999', GenericInvalidReason::InvalidComponent],
    ] as [$input, $reason]) {
        expect(Naics2022::check($input))->toBe($reason)->and(Naics2022::tryParse($input))->toBeNull()
            ->and(Naics2022::isValid($input))->toBeFalse();
        try {
            new Naics2022($input);
            test()->fail('Accepted an invalid US national industry.');
        } catch (InvalidNaics2022Exception $e) {
            expect($e->reason)->toBe($reason);
        }
    }
});

it('draws from the immutable six-digit US population using one portable bounded draw', function (): void {
    expect(class_exists(Naics2022::class))->toBeTrue();
    // Independent uint32 mulberry32 applied to the official ordered national workbook.
    mt_srand(1708);
    $untouched = mt_rand();
    mt_srand(1708);
    foreach ([0 => '326160', 1 => '486910', 42 => '482112', -1 => '711320', 1216 => '111110', 43 => '928120'] as $seed => $code) {
        $draw = fn () => Naics2022::fake(seed: $seed, now: new DateTimeImmutable('1900-12-31'));
        expect($draw)->not->toThrow(TypeError::class);
        $value = $draw();
        expect($value)->toBeInstanceOf(Fakeable::class)->and($value->value())->toBe($code)
            ->and(Naics2022::isValid($code))->toBeTrue()
            ->and(Naics2022::fake(seed: $seed + 4_294_967_296, now: new DateTimeImmutable('2100-01-01'))->compact())->toBe($code);
    }
    expect(mt_rand())->toBe($untouched);
    foreach ([true, false] as $omit) {
        mt_srand(98761);
        $expectedSeed = mt_rand(0, 0x7fffffff);
        $next = mt_rand();
        $expected = Naics2022::fake(seed: $expectedSeed)->value();
        mt_srand(98761);
        $value = $omit ? Naics2022::fake() : Naics2022::fake(seed: null);
        expect($value->compact())->toBe($expected)->and(mt_rand())->toBe($next);
    }
});

it('reuses the US membership and title resources independently', function (): void {
    $labels = new ReflectionProperty(Naics2022Catalog::class, 'labels');
    $members = new ReflectionProperty(Naics2022Catalog::class, 'members');
    $members->setValue(null, [111110 => true]);
    $industry = Naics2022::fake(seed: 42);
    expect($industry->compact())->toBe('111110')->and($labels->getValue())->toBeNull()
        ->and($industry->label())->toBe('Soybean Farming');
    $labels->setValue(null, [111110 => 'Cached title']);
    expect($industry->label())->toBe('Cached title')->and($members->getValue())->toBe([111110 => true]);
});
