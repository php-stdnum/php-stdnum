<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\TN\Mf;

it('validates the qualified Mf field and its boundaries', function (): void {
    expect(class_exists(Mf::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/tn-mf.json');
    expect($rows)->toHaveCount(142);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Mf::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Mf::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Mf::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Mf::corroboration())->toBe([])
        ->and(method_exists(Mf::class, 'fake'))->toBeTrue();
});

it('preserves the Mf field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Mf::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Mf::class, '0000042JAE042', '42/j/A/e/042', '0000042J//A/E/042', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Mf::parse('0000042JAE042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('keeps registration and supplier fields distinct while expanding abbreviated bodies', function (): void {
    expect(class_exists(Mf::class))->toBeTrue();
    foreach (['42l' => '0000042L', '42lAm000' => '0000042LAM000', '42/l/a/m/007' => '0000042LAM007'] as $input => $canonical) {
        expect(Outcome::of(fn () => Mf::parse($input)->compact()))->toBe($canonical);
    }
});
