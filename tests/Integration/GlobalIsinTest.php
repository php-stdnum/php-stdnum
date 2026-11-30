<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Bic;
use Stdnum\Global\Iban;
use Stdnum\Global\Isin;
use Stdnum\Global\Lei;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Scheme;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('selects ISIN by global scheme and security purpose without inferring a national jurisdiction', function (): void {
    expect(class_exists(Isin::class))->toBeTrue();
    $entry = Registry::resolve('GLOBAL.ISIN');
    expect($entry)->toBe([
        'class' => Isin::class, 'iso' => null, 'scheme' => 'global', 'kind' => 'security',
        'name' => 'International Securities Identification Number', 'localName' => null,
        'abbreviation' => 'ISIN', 'id' => 'global.isin',
    ])->and(Registry::resolve(Isin::class))->toBe($entry)
        ->and(Registry::idFor(Isin::class))->toBe('global.isin')
        ->and(is_a(Isin::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Isin::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach ([Scope::global(), Scope::kind(Kind::Security), Scope::everything()] as $scope) {
        $matches = array_values(array_filter(iterator_to_array(Stdnum::detect('DE0001234565', $scope)), static fn ($candidate): bool => $candidate->id === Isin::class));
        expect($matches)->toHaveCount(1);
        $candidate = $matches[0];
        expect($candidate->iso)->toBeNull()->and($candidate->scheme())->toBe(Scheme::Global)
            ->and($candidate->kinds)->toBe([Kind::Security]);
    }
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.isin', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Security);
        foreach (Region::cases() as $region) {
            expect(array_column(Scope::of($kind, $region)->resolve(), 'id'))->not->toContain('global.isin');
        }
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.isin');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.isin');
    }
});

it('preserves ISIN national leading zeros and explicit disclosure through the shared codec', function (): void {
    expect(class_exists(Isin::class))->toBeTrue();
    // Independently constructed DE + 000 + numeric WKN123456 + international control5.
    $codec = new IdentifierCodec('global.isin');
    $number = $codec->parse(" \tde0001234565\r\n");
    $presenter = new IdentifierPresenter();
    expect($number::class)->toBe(Isin::class)->and($number->compact())->toBe('DE0001234565')
        ->and($codec->parse($number)::class)->toBe(Isin::class)
        ->and($codec->parse($number)->compact())->toBe('DE0001234565')
        ->and($presenter->present($number, 'masked'))->toBe('D**********5')
        ->and($presenter->present($number, 'canonical'))->toBe('DE0001234565')
        ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'global.isin', 'iso' => null, 'scheme' => 'global', 'kinds' => ['security'],
        ]);
    foreach ([Bic::parse('ABCDBE22'), Iban::parse('DE44000000010000000001'), Lei::parse('00000000000000000098')] as $wrong) {
        try {
            $codec->parse($wrong);
            test()->fail('Global schemes retain their exact selected native object.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')
                ->and($error->getMessage())->not->toContain($wrong->compact())
                ->and($error->getPrevious())->toBeNull();
        }
    }
});
