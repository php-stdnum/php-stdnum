<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\TW\Natid;

beforeEach(function (): void {
    expect(class_exists(Natid::class))->toBeTrue();
});

it('applies the source-qualified Natid grammar and typed rejections', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/tw-natid.json');
    expect($rows)->toHaveCount(89);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Natid::check($row['input']))->toBe($reason)
            ->and(Natid::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Natid::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Natid::check('A'.str_repeat('0', 127)))->toBe(Reason::InvalidLength)
        ->and(Natid::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Natid::corroboration())->toBe([])
        ->and(method_exists(Natid::class, 'fake'))->toBeTrue();
});

it('masks Natid and permits explicit canonical disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Natid::class, 'A100000001', 'A100000001', 'A800000001', Reason::InvalidFormat)))->toBeNull();
    $object = Natid::parse('A100000001');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('constructs the documented B12 profile with one portable draw', function (): void {
    foreach ([0 => 'B122664297', 1 => 'B126270737', 2 => 'B127342509', 3 => 'B127202260', 42 => 'B126011032', -1 => 'B128964223', 23 => 'B120927228', 14056 => 'B120000713'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Natid::fake(seed: $seed)->value()))->toBe($canonical)
            ->and(Outcome::of(fn () => Natid::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($canonical);
    }
    mt_srand(101);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(101);
    expect(Outcome::of(fn () => Natid::fake()->value()))->toBe(Outcome::of(fn () => Natid::fake(seed: $seed)->value()))
        ->and(mt_rand())->toBe($next);
});
