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
use Stdnum\TW\Ui;

beforeEach(function (): void {
    expect(class_exists(Ui::class))->toBeTrue();
});

it('checks the independently adjudicated Taiwan UI number fixture corpus', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/tw-ui.json');
    expect($rows)->toHaveCount(268);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Outcome::of(fn () => Ui::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Ui::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Ui::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Ui::check('A8'.str_repeat('0', 126)))->toBe(Reason::InvalidLength)
        ->and(Ui::check(str_repeat('7', 129)))->toBe(InputRejection::TooLarge)
        ->and(Ui::corroboration())->toBe([])
        ->and(method_exists(Ui::class, 'fake'))->toBe(true);
});

it('protects the Taiwan UI number across native disclosure surfaces', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Ui::class, 'A900000016', 'A900000016', 'A100000001', Reason::InvalidFormat)))->toBeNull();
    $object = Ui::parse('A900000016');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('constructs standard Taiwan UI number controls with a single portable serial draw', function (): void {
    foreach ([0 => 'A902664296', 1 => 'A906270736', 3 => 'A907202269', 11 => 'A905115870', -1 => 'A908964222', 42 => 'A906011031', 23 => 'A900927227', 14056 => 'A900000712'] as $seed => $expected) {
        expect(Outcome::of(fn () => Ui::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Ui::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($expected);
    }
    mt_srand(121);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(121);
    expect(Outcome::of(fn () => Ui::fake()->value()))->toBe(Outcome::of(fn () => Ui::fake(seed: $seed)->value()))
        ->and(mt_rand())->toBe($next);
});
