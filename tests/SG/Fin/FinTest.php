<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\SG\Fin;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Fin representations and boundaries', function (): void {
    expect(class_exists(Fin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/sg-fin.json');
    expect($rows)->toHaveCount(65);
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
    expect(Outcome::of(fn () => Disclosure::verify(Fin::class, 'G0000000Q', 'g0000000q', 'S0000000Q', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Fin::parse('g0000000q'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
