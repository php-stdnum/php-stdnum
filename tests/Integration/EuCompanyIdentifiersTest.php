<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\FI\Ytunnus;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\PL\Regon;
use Stdnum\Registry\Registry;
use Stdnum\SE\Orgnr;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers each company identifier separately from its VAT neighbour', function (): void {
    foreach ([['pl.regon', Regon::class, Iso::PL], ['fi.ytunnus', Ytunnus::class, Iso::FI], ['se.orgnr', Orgnr::class, Iso::SE]] as [$id, $class, $iso]) {
        expect(class_exists($class))->toBeTrue();
        $row = Registry::resolve($id);
        expect($row['class'])->toBe($class)->and($row['iso'])->toBe($iso->value)
            ->and($row)->not->toHaveKey('scheme')->and(Registry::kindsOf($row))->toBe(['company'])
            ->and(Registry::idFor($class))->toBe($id)->and(Registry::resolve($class))->toBe($row)
            ->and($class::corroboration())->toBe([Corroboration::Checksum])
            ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
            ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse()
            ->and(array_column(Scope::country($iso)->resolve(), 'class'))->toContain($class)
            ->and(array_column(Scope::kind(Kind::Company)->resolve(), 'class'))->toContain($class)
            ->and(array_column(Scope::global()->resolve(), 'class'))->not->toContain($class);
    }
});

it('preserves textual leading zeros and masks every company identifier through generic codecs', function (): void {
    // Independent arithmetic: both MOD11 zero bodies have control0;
    // Orgnr body002000000 contributes4 under MOD10, hence control6.
    foreach ([['pl.regon', Regon::class, '000000000'], ['fi.ytunnus', Ytunnus::class, '00000000'], ['se.orgnr', Orgnr::class, '0020000006']] as [$id, $class, $raw]) {
        expect(class_exists($class))->toBeTrue();
        $codec = new IdentifierCodec($id);
        $number = $codec->parse($raw);
        $reparsed = $codec->parse($number);
        expect($number)->toBeInstanceOf($class)->and($number->value())->toBe($raw)
            ->and($reparsed)->toBeInstanceOf($class)->and($reparsed->compact())->toBe($raw)
            ->and((new IdentifierPresenter())->present($number, 'masked'))->toBe(str_repeat('*', strlen($raw)))
            ->and((new IdentifierPresenter())->present($number, 'canonical'))->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"');
        expect($codec->check(substr($raw, 0, -1).(((int) substr($raw, -1) + 1) % 10)))
            ->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('keeps company and VAT object identities separate even when their digits coincide', function (): void {
    expect(class_exists(Ytunnus::class))->toBeTrue()->and(class_exists(Orgnr::class))->toBeTrue()
        ->and(class_exists(Regon::class))->toBeTrue();
    $pairs = [
        ['fi.ytunnus', \Stdnum\FI\Vat::parse('00000000')],
        ['fi.vat', Ytunnus::parse('00000000')],
        ['se.orgnr', \Stdnum\SE\Vat::parse('002000000601')],
        ['se.vat', Orgnr::parse('0020000006')],
        ['pl.regon', \Stdnum\PL\Vat::parse('0000000000')],
    ];
    foreach ($pairs as [$id, $number]) {
        try {
            (new IdentifierCodec($id))->parse($number);
            test()->fail('A selected company or VAT codec must preserve object identity.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($number->compact());
        }
    }
});

it('adds the Finnish checksum candidate while preserving the VAT candidate and its evidence', function (): void {
    expect(class_exists(Ytunnus::class))->toBeTrue();
    $matches = Stdnum::detect('00000000', Scope::country(Iso::FI));
    expect(array_column($matches->all(), 'id'))->toBe([\Stdnum\FI\Vat::class, Ytunnus::class])
        ->and($matches->isAmbiguous())->toBeTrue()->and($matches->best())->toBeNull();
    foreach ($matches as $candidate) {
        expect($candidate->corroborations)->toBe([Corroboration::Checksum])
            ->and($candidate->parsed?->compact())->toBe('00000000');
    }
});

it('keeps organisational and personal Swedish scopes distinct without inferring VAT registration', function (): void {
    expect(class_exists(Orgnr::class))->toBeTrue();
    $matches = Stdnum::detect('0020000006', Scope::country(Iso::SE));
    expect(array_column($matches->all(), 'id'))->toBe([Orgnr::class])
        ->and($matches->best()?->parsed?->compact())->toBe('0020000006');
    expect(Orgnr::check('002000000601'))->not->toBeNull()
        ->and(Orgnr::check('SE002000000601'))->toBe(GenericInvalidReason::InvalidFormat);
});
