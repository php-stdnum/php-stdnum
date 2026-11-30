<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\FR\Siren;
use Stdnum\FR\Siret;
use Stdnum\FR\Vat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('selects the two French business identities through the existing company facet', function (): void {
    foreach ([Siren::class => 'fr.siren', Siret::class => 'fr.siret'] as $class => $id) {
        expect(class_exists($class))->toBeTrue();
        $entry = Registry::resolve(strtoupper($id));
        expect($entry['class'])->toBe($class)->and($entry['iso'])->toBe('FR')
            ->and(Registry::kindsOf($entry))->toBe(['company'])
            ->and(Registry::resolve($class))->toBe($entry)
            ->and(Registry::idFor($class))->toBe($id)
            ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
            ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse();
        foreach ([Scope::country(Iso::FR), Scope::region(Region::EU), Scope::kind(Kind::Company), Scope::everything()] as $scope) {
            expect(array_column($scope->resolve(), 'id'))->toContain($id);
        }
        foreach ([Kind::Person, Kind::Vat, Kind::Tax, Kind::Bank, Kind::Security, Kind::Product] as $kind) {
            expect(array_column(Scope::kind($kind)->resolve(), 'id'))->not->toContain($id);
        }
    }
});

it('retains significant French zeros and exact selected objects through generic presentation', function (): void {
    // Independently frozen before production: forward digit products and brute-force
    // control agree. NIC00014 itself fails Luhn; the whole SIRET clears it.
    foreach ([Siren::class => ['fr.siren', '001234566', '001 234 566', '0*******6'], Siret::class => ['fr.siret', '00123456600014', '001 234 566 00014', '0************4']] as $class => [$id, $canonical, $spelling, $masked]) {
        expect(class_exists($class))->toBeTrue();
        $codec = new IdentifierCodec($id);
        $value = $codec->parse($spelling);
        $presenter = new IdentifierPresenter();
        expect($value::class)->toBe($class)->and($value->compact())->toBe($canonical)
            ->and($codec->parse($value)::class)->toBe($class)
            ->and($presenter->present($value, 'masked'))->toBe($masked)
            ->and($presenter->present($value, 'canonical'))->toBe($canonical)
            ->and($presenter->metadata($value, ['type', 'iso', 'kinds']))->toBe(['type' => $id, 'iso' => 'FR', 'kinds' => ['company']]);
        $matches = array_values(array_filter(iterator_to_array(Stdnum::detect($canonical, Scope::country(Iso::FR))), static fn ($candidate): bool => $candidate->id === $class));
        expect($matches)->toHaveCount(1);
        $wrong = Vat::parse('73700000003');
        try {
            $codec->parse($wrong);
            test()->fail('Selection must retain the native identity.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($wrong->compact());
        }
    }
    expect(Siret::parse('00123456600014')->siren)->toBe('001234566')
        ->and(Siret::parse('00123456600014')->nic)->toBe('00014');
});
