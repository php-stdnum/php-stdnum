<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GB\Nhs;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks every NHS control residue and the specified input spellings', function (): void {
    expect(class_exists(Nhs::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/gb-nhs.json');
    expect($rows)->toHaveCount(195);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Nhs::check($row['input']))->toBe($reason)
            ->and(Nhs::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Nhs::corroboration())->toBe([Corroboration::Checksum]);
});

it('protects a published NHS test identity including both grouped spellings', function (): void {
    expect(class_exists(Nhs::class))->toBeTrue();
    foreach (['969-411-6422', '969 411 6422'] as $spelling) {
        expect(Outcome::of(fn () => Disclosure::verify(Nhs::class, '9694116422', $spelling, '9694116423', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    }
    expect(array_values((array) Nhs::parse('000-000-0000'))[0])->toBeInstanceOf(SensitiveParameterValue::class)
        ->and(Nhs::parse('000-000-0000')->compact())->toBe('0000000000');
});

it('draws NHS numbers in the synthetic series and redraws unusable bodies', function (): void {
    expect(class_exists(Nhs::class))->toBeTrue();
    foreach ([0 => '9992664290', 1 => '9996270734', 2 => '9992852968', 7 => '9990117047', 12 => '9990756678', 42 => '9996011038', -1 => '9998964229'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Nhs::fake(seed: $seed)->compact()))->toBe($canonical)
            ->and(Outcome::of(fn () => Nhs::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2000-01-01'))->compact()))->toBe($canonical);
    }
});
