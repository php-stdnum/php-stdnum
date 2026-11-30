<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason as Reason;
use Stdnum\IN\Cin;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Cin::class))->toBeTrue();
});

it('checks the issuing authority representation and independent lexical boundaries', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/in-cin.json');
    expect($rows)->toHaveCount(60);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Outcome::of(fn () => Cin::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Cin::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Cin::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Cin::check(str_repeat('9', 129)))->toBe(InputRejection::TooLarge)
        ->and(Cin::corroboration())->toBe([]);
});

it('returns canonical text, masks on request, hides debug output and retains the redacted typed reason', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Cin::class, 'U01122GJ2022PTC134712', 'U01122GJ2022PTC134712', 'U01122GJ2022PT0134712', Reason::InvalidFormat)))->toBeNull();
    $fields = array_values((array) Cin::parse('U01122GJ2022PTC134712'));
    expect($fields)->toHaveCount(1)->and($fields[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independent first-draw anchors within the published formation domain', function (): void {
    $anchors = [
        42 => 'U01122GJ2022PTC134760',
        -1 => 'U01122GJ2022PTC134789',
        0 => 'U01122GJ2022PTC134726',
        1 => 'U01122GJ2022PTC134762',
        35 => 'U01122GJ2022PTC134700',
        43 => 'U01122GJ2022PTC134799',
    ];
    foreach ($anchors as $seed => $expected) {
        expect(Outcome::of(fn () => Cin::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Cin::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($expected);
    }
    mt_srand(121);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(121);
    expect(Outcome::of(fn () => Cin::fake()->value()))->toBe(Outcome::of(fn () => Cin::fake(seed: $seed)->value()))
        ->and(mt_rand())->toBe($next);
});
