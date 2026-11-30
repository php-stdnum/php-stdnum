<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Eid;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the Eid boundaries against independent authority vectors', function (): void {
    expect(class_exists(Eid::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-eid.json');
    expect($rows)->toHaveCount(248);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Eid::check($row['input']))->toBe($reason)
            ->and(Eid::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Eid::corroboration())->toBe([Corroboration::Checksum]);
});

it('protects the Eid canonical value and every implicit disclosure surface', function (): void {
    expect(class_exists(Eid::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Eid::class, '89049032123451234512345678901235', '89049032123451234512345678901235', '89049032123451234512345678901236', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    expect(array_values((array) Eid::parse('89049032123451234512345678901235')))->toHaveCount(1)
        ->and(array_values((array) Eid::parse('89049032123451234512345678901235'))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independently computed Eid Faker anchors and seed wrapping', function (): void {
    expect(class_exists(Eid::class))->toBeTrue();
    foreach ([0 => '89049032123451234512345678901235', 1 => '89049032112341234012345678901375', 2 => '89049032112341234012345678901375', 7 => '89049032123451234512345678901235', 42 => '89049032112341234012345678901375', -1 => '89049032112341234012345678901375'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Eid::fake(seed: $seed)->compact()))->toBe($canonical)
            ->and(Outcome::of(fn () => Eid::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe($canonical);
    }
});
