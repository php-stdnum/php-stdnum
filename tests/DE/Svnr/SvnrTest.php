<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\DE\Svnr;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Svnr::class))->toBeTrue();
});

it('checks permanent pension area numbers, statutory controls and both printed groupings', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/de-svnr.json');
    expect($rows)->toHaveCount(182);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Svnr::check($row['input']))->toBe($reason)
            ->and(Svnr::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Svnr::tryParse($row['input'])?->value()))
            ->toBe($row['valid'] ? str_replace(' ', '', $row['input']) : null);
    }
    expect(Svnr::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Svnr::corroboration())->toBe([Corroboration::Checksum, Corroboration::RegionTable]);
});

it('protects pension insurance numbers and requires explicit raw disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Svnr::class, '13010180A009', '13 010180 A 009', '13010180A008', Reason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Svnr::parse('13010180A009'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('draws a two-place serial in the statutory ordinary formation profile', function (): void {
    foreach ([0 => '13010180A269', 1 => '13010180A624', 42 => '13010180A602', -1 => '13010180A895', 43 => '13010180A997'] as $seed => $expected) {
        expect(Outcome::of(fn () => Svnr::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Svnr::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($expected);
    }
    mt_srand(101);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(101);
    expect(Outcome::of(fn () => Svnr::fake()->value()))->toBe(Outcome::of(fn () => Svnr::fake(seed: $seed)->value()))
        ->and(mt_rand())->toBe($next);
});
