<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GB\Upn;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the independent Upn corpus through its public entry points', function (): void {
    expect(class_exists(Upn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/gb-upn.json');
    expect($rows)->toHaveCount(103);
    foreach ($rows as $row) {
        $raw = $row['input'];
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Upn::check($raw)))->toBe($reason)
            ->and(Outcome::of(fn () => Upn::isValid($raw)))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Upn::tryParse($raw) !== null))->toBe($row['valid']);
    }
    expect(method_exists(Upn::class, 'fake'))->toBeTrue();
});

it('protects explicit and implicit Upn disclosures', function (): void {
    expect(class_exists(Upn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Upn::class, 'H801200001001', 'H801200001001', 'J801200001001', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = (array) Upn::parse('H801200001001');
    expect(array_values($properties)[0])->toBeInstanceOf(SensitiveParameterValue::class)
        ->and(Upn::corroboration())->toBe([Corroboration::Checksum]);
});
