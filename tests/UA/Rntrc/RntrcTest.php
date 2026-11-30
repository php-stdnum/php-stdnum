<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\UA\Rntrc;

beforeEach(function (): void {
    expect(class_exists(Rntrc::class))->toBeTrue();
});

it('checks the Rntrc corpus with independently derived reasons and preserved canonical text', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ua-rntrc.json');
    expect($rows)->toHaveCount(33);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Rntrc::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Rntrc::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Rntrc::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Rntrc::corroboration())->toBe([])
        ->and(method_exists(Rntrc::class, 'fake'))->toBeTrue();
});

it('protects Rntrc and explicitly reveals every canonical digit', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Rntrc::class, '1234567890', '1234567890', '1X34567890', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Rntrc::parse('1234567890'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
