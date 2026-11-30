<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\JP\CorporateNumber;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(CorporateNumber::class))->toBeTrue();
});

it('checks the independently adjudicated Japanese Corporate Number fixture corpus', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/jp-corporate-number.json');
    expect($rows)->toHaveCount(321);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Outcome::of(fn () => CorporateNumber::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => CorporateNumber::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => CorporateNumber::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(CorporateNumber::check(str_repeat('0', 128)))->toBe(Reason::InvalidLength)
        ->and(CorporateNumber::check(str_repeat('7', 129)))->toBe(InputRejection::TooLarge)
        ->and(CorporateNumber::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(CorporateNumber::class, 'fake'))->toBe(true);
});

it('protects the Japanese Corporate Number across native disclosure surfaces', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(CorporateNumber::class, '8700110005901', '8700110005901', '9700110005901', Reason::InvalidChecksum)))->toBeNull();
    $object = CorporateNumber::parse('8700110005901');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('constructs standard Japanese Corporate Number controls with a single portable serial draw', function (): void {
    foreach ([0 => '1700000266429', 1 => '4700000627073', -1 => '2700000896422', 42 => '4700000601103', 23 => '5700000092722', 14056 => '7700000000071'] as $seed => $expected) {
        expect(Outcome::of(fn () => CorporateNumber::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => CorporateNumber::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($expected);
    }
    mt_srand(121);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(121);
    expect(Outcome::of(fn () => CorporateNumber::fake()->value()))->toBe(Outcome::of(fn () => CorporateNumber::fake(seed: $seed)->value()))
        ->and(mt_rand())->toBe($next);
});
