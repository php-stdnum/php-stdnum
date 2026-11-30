<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\Eid;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Eid field and its boundaries', function (): void {
    expect(class_exists(Eid::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/be-eid.json');
    expect($rows)->toHaveCount(56);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace('-', '', $row['input']) : null;
        expect(Outcome::of(fn () => Eid::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Eid::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Eid::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Eid::corroboration())->toBe([])
        ->and(method_exists(Eid::class, 'fake'))->toBeTrue();
});

it('preserves the Eid field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Eid::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Eid::class, '595000004260', '595-0000042-60', '615000004260', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) Eid::parse('595000004260'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
