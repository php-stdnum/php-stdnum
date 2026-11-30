<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AO\Bi;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Bi field and its boundaries', function (): void {
    expect(class_exists(Bi::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ao-bi.json');
    expect($rows)->toHaveCount(54);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Bi::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Bi::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Bi::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Bi::corroboration())->toBe([])
        ->and(method_exists(Bi::class, 'fake'))->toBeTrue();
});

it('preserves the Bi field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Bi::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Bi::class, '000000042AB017', '000000042AB017', '000000042AB01Z', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Bi::parse('000000042AB017'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
