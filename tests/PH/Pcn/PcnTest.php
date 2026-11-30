<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\PH\Pcn;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Pcn representations and boundaries', function (): void {
    expect(class_exists(Pcn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ph-pcn.json');
    expect($rows)->toHaveCount(36);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Pcn::check($row['input']))->toBe($reason)
            ->and(Pcn::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Pcn::corroboration())->toBe([])
        ->and(method_exists(Pcn::class, 'fake'))->toBeTrue();
});

it('preserves canonical Pcn text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Pcn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Pcn::class, '0000000000000007', '0000-0000-0000-0007', '0000-0000-0000-X007', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Pcn::parse('0000-0000-0000-0007'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independent Pcn Faker anchors including seed wrapping', function (): void {
    expect(class_exists(Pcn::class))->toBeTrue();
    foreach ([0 => '2664000322321462', 1 => '6270002752749810', 2 => '7342324928525379', 7 => '0117061997696990', 42 => '6011448285246697', -1 => '8964189471569440', 268 => '9785455775766038', 324 => '2123029819782929'] as $seed => $value) {
        expect(Outcome::of(fn () => Pcn::fake(seed: $seed)->compact()))->toBe($value)
            ->and(Outcome::of(fn () => Pcn::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe($value);
    }
});
