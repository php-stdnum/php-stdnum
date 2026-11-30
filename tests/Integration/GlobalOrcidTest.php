<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Isni;
use Stdnum\Global\Orcid;
use Stdnum\Global\OrcidFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers ORCID as its own global public identity with no holder or existence capability', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.orcid');
    $entry = Registry::resolve('global.orcid');
    expect($entry['class'])->toBe(Orcid::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['public_identity'])
        ->and(Registry::idFor(Orcid::class))->toBe('global.orcid')
        ->and(Registry::resolve(Orcid::class))->toBe($entry)
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.orcid')
        ->and(is_a(Orcid::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Orcid::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.orcid', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::PublicIdentity);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.orcid');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.orcid');
    }
});

it('keeps ORCID URI input compact in the generic codec with canonical, masked and URI presentations', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.orcid');
    $codec = new IdentifierCodec('global.orcid');
    $presenter = new IdentifierPresenter();
    // Constructed body ending1 has weighted sum2;2+10 is1 modulo11. No assignment claim.
    foreach (['000000000000001X', '0000-0000-0000-001X', 'https://orcid.org/0000-0000-0000-001X'] as $input) {
        $number = $codec->parse(" \t".$input."\r\n");
        expect($number::class)->toBe(Orcid::class)->and($number->compact())->toBe('000000000000001X')
            ->and($presenter->present($number, 'masked'))->toBe('0**************X')
            ->and($presenter->present($number, 'canonical'))->toBe('000000000000001X')
            ->and($presenter->present($number, OrcidFormat::Separated))->toBe('0000-0000-0000-001X')
            ->and($presenter->present($number, OrcidFormat::Uri))->toBe('https://orcid.org/0000-0000-0000-001X')
            ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
                'type' => 'global.orcid', 'iso' => null, 'scheme' => 'global', 'kinds' => ['public_identity'],
            ])
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"000000000000001X"');
    }
    expect(fn () => $codec->parse(1234567890123456))->toThrow(InputTypeException::class);
    foreach (['isAssigned', 'isRegistered', 'isAuthenticated', 'exists', 'getHuman', 'getResearcher', 'getBirthDate', 'getNationality', 'getAffiliation', 'toIsni', 'toUri'] as $method) {
        expect(method_exists(Orcid::class, $method))->toBeFalse();
    }
});

it('keeps explicit ORCID and ISNI objects separate while reporting shared numeric arithmetic as ambiguity', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.orcid');
    $raw = '000000000000001X';
    $orcid = Orcid::parse($raw);
    $isni = Isni::parse($raw);
    expect($orcid::class)->not->toBe($isni::class)->and($orcid->compact())->toBe($isni->compact());
    foreach (['global.orcid' => $isni, 'global.isni' => $orcid] as $type => $wrong) {
        expect(fn () => (new IdentifierCodec($type))->parse($wrong))->toThrow(InputTypeException::class);
    }
    foreach ([Scope::global(), Scope::everything(), Scope::kind(Kind::PublicIdentity)] as $scope) {
        $candidates = Stdnum::detect($raw, $scope);
        expect(array_column(iterator_to_array($candidates), 'id'))->toContain(Isni::class, Orcid::class)
            ->and($candidates->isAmbiguous())->toBeTrue();
    }
    expect(array_column(iterator_to_array(Stdnum::detect('https://orcid.org/0000-0000-0000-001X', Scope::global())), 'id'))->toBe([Orcid::class]);
    expect(Isni::isValid('https://orcid.org/0000-0000-0000-001X'))->toBeFalse();
    foreach (['https://sandbox.orcid.org/0000-0000-0000-001X', 'http://orcid.org/0000-0000-0000-001X', 'https://isni.org/isni/000000000000001X'] as $input) {
        expect((new IdentifierCodec('global.orcid'))->check($input))->not->toBeNull();
    }
});
