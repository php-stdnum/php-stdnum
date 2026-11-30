<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\ET\Fin;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Fin representations and boundaries', function (): void {
    expect(class_exists(Fin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/et-fin.json');
    expect($rows)->toHaveCount(32);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Fin::check($row['input']))->toBe($reason)
            ->and(Fin::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Fin::corroboration())->toBe([])
        ->and(method_exists(Fin::class, 'fake'))->toBeFalse();
});

it('preserves canonical Fin text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Fin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Fin::class, '000000000007', '000000000007', '00000000000A', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Fin::parse('000000000007'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
