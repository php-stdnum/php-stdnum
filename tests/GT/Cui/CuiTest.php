<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\GT\Cui;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Cui field and its boundaries', function (): void {
    expect(class_exists(Cui::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/gt-cui.json');
    expect($rows)->toHaveCount(63);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace(' ', '', $row['input']) : null;
        expect(Outcome::of(fn () => Cui::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Cui::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Cui::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Cui::corroboration())->toBe([])
        ->and(method_exists(Cui::class, 'fake'))->toBeTrue();
});

it('preserves the Cui field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Cui::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Cui::class, '0000042000099', '0000 04200 0099', '0000-04200-0099', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Cui::parse('0000042000099'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
