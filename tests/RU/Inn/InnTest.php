<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\BranchFaceted;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\RU\Inn;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Inn::class))->toBeTrue();
});

it('checks the Inn corpus with independently derived reasons and preserved canonical text', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ru-inn.json');
    expect($rows)->toHaveCount(295);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Inn::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Inn::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Inn::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Inn::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Inn::class, 'fake'))->toBeTrue();
});

it('protects Inn and explicitly reveals every canonical digit', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Inn::class, '0123456788', '0123456788', '0123456789', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Inn::parse('0123456788'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('returns only the tax and holder facets of the accepted INN width', function (): void {
    $organisation = Inn::parse('0123456788');
    $individual = Inn::parse('012345678943');
    expect($organisation)->toBeInstanceOf(BranchFaceted::class)
        ->and($organisation->kinds())->toBe([Kind::Tax, Kind::Company])
        ->and($individual->kinds())->toBe([Kind::Tax, Kind::Person]);
});
