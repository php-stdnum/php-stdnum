<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\BusinessNumber;
use Stdnum\CA\Itn;
use Stdnum\CA\Qst;
use Stdnum\CA\Sin;
use Stdnum\CA\Ttn;
use Stdnum\Detection\Scope;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Tests\CA\BusinessNumber\TestVectors;

it('registers BN format-only selection in CA Tax and explicit broad detection', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    expect(array_column(Registry::all(), 'class'))->toContain(BusinessNumber::class);
    expect(Registry::resolve('ca.business_number')['class'])->toBe(BusinessNumber::class);
    foreach ([Scope::country(Iso::CA), Scope::kind(Kind::Tax), Scope::everything()] as $scope) {
        $all = Stdnum::detect('012345678', $scope)->all();
        $matches = array_values(array_filter($all, static fn ($candidate): bool => $candidate->id === BusinessNumber::class));
        expect($matches)->toHaveCount(1);
        $candidate = $matches[0];
        expect($candidate->iso)->toBe(Iso::CA)->and($candidate->kind)->toBe(Kind::Tax)
            ->and($candidate->kinds)->toBe([Kind::Tax])->and($candidate->matchedFacet)->toBe($scope->matchedFacet())
            ->and($candidate->corroborations)->toBe([])->and($candidate->confidence())->toBe(0)
            ->and($candidate->broadScan)->toBe($scope->isEverything())
            ->and($candidate->parsed)->toBeInstanceOf(BusinessNumber::class)
            ->and($candidate->parsed->compact())->toBe('012345678');
    }
    foreach ([Scope::kind(Kind::Person), Scope::kind(Kind::Company), Scope::kind(Kind::Vat)] as $scope) {
        expect(array_column(Stdnum::detect('012345678', $scope)->all(), 'id'))->not->toContain(BusinessNumber::class);
    }
});

it('reports deliberate nine-digit BN overlaps without converting issuer identities', function (string $peer, string $value): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    expect(array_column(Registry::all(), 'class'))->toContain(BusinessNumber::class);
    expect($peer::isValid($value))->toBeTrue()->and(BusinessNumber::isValid($value))->toBeTrue();
    $list = Stdnum::detect($value, Scope::everything());
    $ids = array_column($list->all(), 'id');
    expect($ids)->toContain($peer, BusinessNumber::class);
    $bn = array_values(array_filter($list->all(), static fn ($candidate): bool => $candidate->id === BusinessNumber::class))[0];
    expect($bn->corroborations)->toBe([])->and($bn->confidence())->toBe(0);
    // Same-country peers may have an unambiguous structural best; a global
    // cross-jurisdiction list cannot identify an issuer from these digits.
    if ($peer !== Itn::class && $peer !== Ttn::class && $peer !== Sin::class) {
        expect($list->isAmbiguous())->toBeTrue()->and($list->best())->toBeNull();
    }
})->with(TestVectors::OVERLAPS);

it('keeps stronger SIN evidence ahead of BN and retains lexical ITN TTN ties', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    expect(array_column(Registry::all(), 'class'))->toContain(BusinessNumber::class);
    $sin = Stdnum::detect('000000018', Scope::country(Iso::CA));
    expect(array_column($sin->all(), 'id'))->toBe([Sin::class, BusinessNumber::class, Qst::class])
        ->and($sin->best()?->id)->toBe(Sin::class)
        ->and($sin->all()[0]->confidence())->toBe(1)->and($sin->all()[1]->confidence())->toBe(0);
    foreach ([['080000000', [Itn::class, Qst::class]], ['010000000', [Qst::class, Ttn::class]]] as [$input, $peers]) {
        $list = Stdnum::detect($input, Scope::country(Iso::CA));
        expect(array_column($list->all(), 'id'))->toBe([BusinessNumber::class, ...$peers])
            ->and($list->isAmbiguous())->toBeTrue()->and($list->best())->toBeNull()
            ->and(array_map(static fn ($candidate): int => $candidate->confidence(), $list->all()))->toBe([0, 0, 0]);
    }
});

it('rejects wrongly selected BN and peer objects even when their canonical strings coincide', function (string $peer, string $value): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    expect(array_column(Registry::all(), 'class'))->toContain(BusinessNumber::class);
    $bn = BusinessNumber::parse($value);
    $other = $peer::parse($value);
    expect((new IdentifierCodec('ca.business_number'))->parse($bn)::class)->toBe(BusinessNumber::class);
    foreach ([[BusinessNumber::class, $other], [$peer, $bn]] as [$selected, $object]) {
        try {
            (new IdentifierCodec($selected))->parse($object);
            test()->fail('Lexical overlap must not authorize a different selected identifier object.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type');
        }
    }
    expect(static fn () => BusinessNumber::parse($other))->toThrow(TypeError::class);
})->with(TestVectors::OVERLAPS);

it('requires explicit canonical BN disclosure and never consumes program account suffixes', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    expect(array_column(Registry::all(), 'class'))->toContain(BusinessNumber::class);
    $presenter = new IdentifierPresenter();
    $bn = BusinessNumber::parse('012345678');
    expect($presenter->present($bn, 'masked'))->toBe('0*******8')
        ->and($presenter->present($bn, 'canonical'))->toBe('012345678')
        ->and($presenter->nullable(null))->toBeNull();
    foreach (['123456789RT0001', '123456789 RT 0001', '123456789RP0001', 'CA123456789'] as $input) {
        expect(BusinessNumber::tryParse($input))->toBeNull()
            ->and(array_column(Stdnum::detect($input, Scope::country(Iso::CA))->all(), 'id'))->not->toContain(BusinessNumber::class);
    }
});
