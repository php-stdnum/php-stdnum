<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\RO\CaenFormat;
use Stdnum\RO\CaenRev2;
use Stdnum\RO\CaenRev3;
use Stdnum\RO\InvalidCaenRev2Exception;
use Stdnum\RO\InvalidCaenRev3Exception;

// For a published class and for the unconstrained Faker, returning a value is
// itself part of the contract. Diagnose a rejected member as a failed assertion.
function caenResult(Closure $read): mixed
{
    try {
        return $read();
    } catch (Throwable $error) {
        test()->fail('Expected a value from the selected CAEN edition, got '.$error::class.': '.$error->getMessage());
    }
}

// INS Orders 337/2007 and 377/2024, class columns. In both annexes 4791
// exists, but its activity changes. The other retail class is edition-exclusive.
dataset('CAEN national editions', [
    [CaenRev2::class, InvalidCaenRev2Exception::class, '4719', '4712', 'Comerţ cu amănuntul prin intermediul caselor de comenzi sau prin Internet'],
    [CaenRev3::class, InvalidCaenRev3Exception::class, '4712', '4719', 'Intermedieri în comerțul cu amănuntul nespecializat'],
]);

it('reads the undotted class from the Romanian annex selected by the caller', function (string $class, string $exception, string $present, string $absent, string $retail): void {
    expect(class_exists($class))->toBeTrue();
    foreach (['0111', $present, '4791', '9900'] as $code) {
        $value = caenResult(fn () => $class::parse($code));
        expect($value->value)->toBe($code)->and($value->value())->toBe($code)
            ->and($value->compact())->toBe($code)->and($value->format())->toBe($code)
            ->and($value->format(CaenFormat::Raw))->toBe($code)->and($value->format(CaenFormat::Masked))->toBe('****')
            ->and((string) $value)->toBe($code)->and(json_encode($value))->toBe('"'.$code.'"')
            ->and($class::tryParse($code)?->compact())->toBe($code)->and($class::isValid($code))->toBeTrue()
            ->and($class::check($code))->toBeNull();
    }
    expect(caenResult(fn () => $class::parse('4791')->label()))->toBe($retail)
        ->and($class::corroboration())->toBe([Corroboration::RegionTable]);
})->with('CAEN national editions');

it('distinguishes notation and length failures from absent national classes', function (string $class, string $exception, string $present, string $absent): void {
    expect(class_exists($class))->toBeTrue();
    foreach ([
        [str_repeat('x', 129), InputRejection::TooLarge], [str_repeat('1', 128), GenericInvalidReason::InvalidLength],
        ['', GenericInvalidReason::InvalidFormat], ['01.11', GenericInvalidReason::InvalidFormat],
        ['01 11', GenericInvalidReason::InvalidFormat], ['+111', GenericInvalidReason::InvalidFormat],
        ['0111 '.chr(0), GenericInvalidReason::InvalidFormat], ["0111\n", GenericInvalidReason::InvalidFormat],
        ['０１１１', GenericInvalidReason::InvalidFormat], ['A', GenericInvalidReason::InvalidFormat],
        ['01', GenericInvalidReason::InvalidLength], ['111', GenericInvalidReason::InvalidLength], ['00111', GenericInvalidReason::InvalidLength],
        ['0000', GenericInvalidReason::InvalidComponent], ['9999', GenericInvalidReason::InvalidComponent], [$absent, GenericInvalidReason::InvalidComponent],
    ] as [$code, $reason]) {
        expect($class::check($code))->toBe($reason)->and($class::tryParse($code))->toBeNull()
            ->and($class::isValid($code))->toBeFalse();
        try {
            $class::parse($code);
            test()->fail('Unexpectedly accepted an invalid CAEN code');
        } catch (InvalidNumberException $error) {
            expect($error::class)->toBe($exception)->and($error->reason)->toBe($reason);
            if (strlen($code) <= 128) {
                expect($error->value)->toBe($code);
            }
        }
    }
})->with('CAEN national editions');

it('samples sorted classes with seed wrap and the caller’s specified MT consumption', function (string $class, array $anchors): void {
    expect(class_exists($class))->toBeTrue();
    mt_srand(9211);
    $first = mt_rand();
    mt_srand(9211);
    foreach ($anchors as $seed => $code) {
        expect(caenResult(fn () => $class::fake(seed: $seed, now: new DateTimeImmutable('1999-01-01'))->compact()))->toBe($code)
            ->and(caenResult(fn () => $class::fake(seed: $seed + 4_294_967_296, now: new DateTimeImmutable('2099-01-01'))->compact()))->toBe($code);
    }
    expect(mt_rand())->toBe($first);
    mt_srand(4567);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    foreach ([false, true] as $explicitNull) {
        mt_srand(4567);
        $value = $explicitNull ? $class::fake(seed: null) : $class::fake();
        expect($value->compact())->toBe($class::fake(seed: $seed)->compact())->and(mt_rand())->toBe($next);
    }
})->with([
    [CaenRev2::class, [0 => '2344', 42 => '4671', -1 => '8424', 1216 => '0111', 43 => '9900']],
    [CaenRev3::class, [0 => '2365', 42 => '4727', -1 => '8610', 1216 => '0111', 43 => '9900']],
]);

it('keeps national class selection independent of label loading and caches each table', function (): void {
    $cache = new ReflectionProperty(\Stdnum\RO\Internal\CaenCatalog::class, 'tables');
    $value = caenResult(fn () => CaenRev2::parse('0111'));
    expect(array_keys($cache->getValue()))->toBe([\Stdnum\EU\NaceRev2::class]);
    expect(caenResult(fn () => $value->label()))->toBe('Cultivarea cerealelor (exclusiv orez), plantelor leguminoase şi a plantelor producătoare de seminţe oleaginoase');
    expect(array_keys($cache->getValue()))->toBe([\Stdnum\EU\NaceRev2::class, 'caen-rev2-labels']);
    // An injected single-row cache lets the test distinguish reuse from a second file read.
    $cache->setValue(null, [\Stdnum\EU\NaceRev2::class => ['0111' => '0111'], 'caen-rev2-labels' => ['0111' => 'cached title']]);
    expect(caenResult(fn () => $value->label()))->toBe('cached title')->and(CaenRev2::fake(seed: 0)->value())->toBe('0111');
    $cache->setValue(null, ['caen-rev3-labels' => []]);
    expect(CaenRev3::fake(seed: 42)->value())->toBe('4727')->and(CaenRev3::isValid('0111'))->toBeTrue();
});

it('keeps the corrected historic class heading apart from the later national annex', function (): void {
    expect(caenResult(fn () => CaenRev2::parse('3250')->label()))->toBe('Fabricarea de dispozitive, aparate şi instrumente medicale şi stomatologice')
        ->and(caenResult(fn () => CaenRev3::parse('3250')->label()))->toBe('Fabricarea de dispozitive, aparate și instrumente medicale stomatologice')
        ->and(CaenRev2::parse('0520')->label())->toBe('Extracţia cărbunelui inferior (PCS<23865 kJ/kg)')
        ->and(CaenRev3::parse('0520')->label())->toBe('Extracția cărbunelui inferior (PCS < 23865 kJ/kg)');
});
