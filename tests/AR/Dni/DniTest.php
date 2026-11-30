<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Dni;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Dni representations and boundaries', function (): void {
    expect(class_exists(Dni::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ar-dni.json');
    expect($rows)->toHaveCount(97);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Dni::check($row['input']))->toBe($reason)
            ->and(Dni::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Dni::corroboration())->toBe([])
        ->and(method_exists(Dni::class, 'fake'))->toBeTrue();
});

it('preserves canonical Dni text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Dni::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Dni::class, 'F1000007', 'F1.000.007', '60.000.000', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) Dni::parse('F1000007'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('admits the last seven-digit prefixed DNI and rejects the next number', function (): void {
    expect(Dni::check('F9.999.999'))->toBeNull()
        ->and(Dni::check('F10.000.000'))->toBe(GenericInvalidReason::InvalidComponent);
});
