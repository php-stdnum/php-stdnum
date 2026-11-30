<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\MA\Ice;
use Stdnum\MA\InvalidIceException;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Ice representations and boundaries', function (): void {
    expect(class_exists(Ice::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ma-ice.json');
    expect($rows)->toHaveCount(52);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Ice::check($row['input']))->toBe($reason)
            ->and(Ice::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Ice::corroboration())->toBe([])
        ->and(method_exists(Ice::class, 'fake'))->toBeTrue();
});

it('preserves canonical Ice text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Ice::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ice::class, '000000001000001', '000000001000001', '00000000100000A', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Ice::parse('000000001000001'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('extracts the fixed-width enterprise field from a full ICE', function (): void {
    // OMPIC illustrates the same enterprise with two different establishments (Moroccan common enterprise identifier (ICE)).
    foreach ([
        ['123456789000057', '123456789'],
        ['123456789000157', '123456789'],
        ['000000001234599', '000000001'],
        ['000000000999900', '000000000'],
    ] as [$full, $enterprise]) {
        $ice = Ice::parse($full);
        expect($ice->rawEnterpriseComponent())->toBe($enterprise)
            ->and($ice->compact())->toBe($full);
    }
});

it('keeps the enterprise field behind explicit disclosure after extraction', function (): void {
    $enterprise = '000012345';
    $ice = Ice::parse($enterprise.'678901');
    expect($ice->rawEnterpriseComponent())->toBe($enterprise)
        ->and($ice->format())->toBe($ice->compact())
        ->and((string) $ice)->toBe($ice->compact())
        ->and(json_encode($ice, JSON_THROW_ON_ERROR))->toBe(json_encode($ice->compact(), JSON_THROW_ON_ERROR))
        ->and($ice->__debugInfo())->toBe([])
        ->and(unserialize(serialize($ice))->compact())->toBe($ice->compact());
    ob_start();
    var_dump($ice);
    expect(ob_get_clean())->not->toContain($enterprise);
    expect(array_values((array) $ice))->toHaveCount(1)
        ->and(array_values((array) $ice)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('requires a complete ICE and gives the component no selector or detection candidate', function (): void {
    $enterprise = '000012345';
    foreach ([
        [$enterprise, GenericInvalidReason::InvalidLength],
        [$enterprise.' 000100', GenericInvalidReason::InvalidFormat],
        [$enterprise.'0001AA', GenericInvalidReason::InvalidFormat],
    ] as [$invalid, $reason]) {
        expect(Ice::tryParse($invalid))->toBeNull()->and(Ice::check($invalid))->toBe($reason);
        try {
            Ice::parse($invalid);
            test()->fail('Expected a rejected full ICE.');
        } catch (InvalidIceException $failure) {
            expect($failure->reason)->toBe($reason)->and($failure->value)->toBe('[redacted]')
                ->and($failure->getMessage())->not->toContain($enterprise)
                ->and($failure->getTraceAsString())->not->toContain($enterprise);
        }
    }
    expect(fn () => Registry::resolve('ma.ice9'))->toThrow(InvalidArgumentException::class);
    $matches = Stdnum::detect($enterprise, Scope::country(Iso::MA))->all();
    expect(array_map(Registry::idFor(...), array_column($matches, 'id')))
        ->not->toContain('ma.ice9')->not->toContain('ma.ice');
});
