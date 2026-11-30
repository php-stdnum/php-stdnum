<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AZ\Fin;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Fin field and its boundaries', function (): void {
    expect(class_exists(Fin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/az-fin.json');
    expect($rows)->toHaveCount(78);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Fin::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Fin::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Fin::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Fin::corroboration())->toBe([])
        ->and(method_exists(Fin::class, 'fake'))->toBeTrue();
});

it('preserves the Fin field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Fin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Fin::class, '0AZ7K2Q', '0AZ7K2Q', '0AZ7I2Q', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Fin::parse('0AZ7K2Q'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
