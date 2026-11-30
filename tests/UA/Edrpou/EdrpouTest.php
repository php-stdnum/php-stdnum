<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\UA\Edrpou;

beforeEach(function (): void {
    expect(class_exists(Edrpou::class))->toBeTrue();
});

it('checks the Edrpou corpus with independently derived reasons and preserved canonical text', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ua-edrpou.json');
    expect($rows)->toHaveCount(31);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Edrpou::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Edrpou::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Edrpou::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Edrpou::corroboration())->toBe([])
        ->and(method_exists(Edrpou::class, 'fake'))->toBeTrue();
});

it('protects Edrpou and explicitly reveals every canonical digit', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Edrpou::class, '12345678', '12345678', '1X345678', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Edrpou::parse('12345678'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
