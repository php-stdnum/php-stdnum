<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\NL\Kvk;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Kvk::class))->toBeTrue();
});

it('checks the issuing authority representation and independent lexical boundaries', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/nl-kvk.json');
    expect($rows)->toHaveCount(35);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Outcome::of(fn () => Kvk::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Kvk::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Kvk::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Kvk::check(str_repeat('9', 129)))->toBe(InputRejection::TooLarge)
        ->and(Kvk::corroboration())->toBe([]);
});

it('returns canonical text, masks on request, hides debug output and retains the redacted typed reason', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Kvk::class, '00001234', '00001234', '000A1234', Reason::InvalidFormat)))->toBeNull();
    $fields = array_values((array) Kvk::parse('00001234'));
    expect($fields)->toHaveCount(1)->and($fields[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independent first-draw anchors within the published formation domain', function (): void {
    $anchors = [
        42 => '69599068',
        -1 => '90006623',
        0 => '90004760',
        2 => '90000102',
        6 => '90001354',
        7 => '68727720',
        12 => '68750110',
    ];
    foreach ($anchors as $seed => $expected) {
        expect(Outcome::of(fn () => Kvk::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Kvk::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($expected);
    }
    mt_srand(121);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(121);
    expect(Outcome::of(fn () => Kvk::fake()->value()))->toBe(Outcome::of(fn () => Kvk::fake(seed: $seed)->value()))
        ->and(mt_rand())->toBe($next);
});
