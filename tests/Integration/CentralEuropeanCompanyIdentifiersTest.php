<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\CZ\Ico;
use Stdnum\Detection\Scope;
use Stdnum\EE\Registrikood;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Registry\Registry;
use Stdnum\SI\Maticna;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers the three registry identities independently of VAT and personal identities', function (): void {
    foreach ([['ee.registrikood', Registrikood::class, Iso::EE], ['cz.ico', Ico::class, Iso::CZ], ['si.maticna', Maticna::class, Iso::SI]] as [$id, $class, $iso]) {
        expect(class_exists($class))->toBeTrue();
        $row = Registry::resolve($id);
        expect($row['class'])->toBe($class)->and($row['iso'])->toBe($iso->value)
            ->and(Registry::idFor($class))->toBe($id)->and(Registry::resolve($class))->toBe($row)
            ->and(Registry::kindsOf($row))->toBe(['company'])
            ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
            ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse()
            ->and(array_column(Scope::country($iso)->resolve(), 'class'))->toContain($class);
    }
});

it('retains textual zeros and full masks through the registry codecs', function (): void {
    // Shape-only EE/CZ; SI independent body000001 has sum2, hence control9.
    foreach ([['ee.registrikood', Registrikood::class, '00000000'], ['cz.ico', Ico::class, '00000001'], ['si.maticna', Maticna::class, '0000019000']] as [$id, $class, $raw]) {
        expect(class_exists($class))->toBeTrue();
        $codec = new IdentifierCodec($id);
        $number = $codec->parse($raw);
        expect($number)->toBeInstanceOf($class)->and($number->value())->toBe($raw)
            ->and($codec->parse($number)->compact())->toBe($raw)
            ->and((new IdentifierPresenter())->present($number, 'masked'))->toBe(str_repeat('*', strlen($raw)))
            ->and((new IdentifierPresenter())->present($number, 'canonical'))->toBe($raw)
            ->and($codec->check(substr($raw, 0, -1).'#'))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('keeps Czech Ico objects separate from the VAT identity using the same digits', function (): void {
    expect(class_exists(Ico::class))->toBeTrue();
    foreach ([['cz.ico', \Stdnum\CZ\Vat::parse('81716753')], ['cz.vat', Ico::parse('81716753')]] as [$id, $number]) {
        try {
            (new IdentifierCodec($id))->parse($number);
            test()->fail('A codec must retain the selected identifier identity.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')
                ->and($error->getMessage())->not->toContain($number->compact());
        }
    }
});

it('uses only enforced evidence for detection and preserves Czech VAT evidence', function (): void {
    expect(class_exists(Ico::class))->toBeTrue();
    $matches = Stdnum::detect('81716753', Scope::country(Iso::CZ));
    $ids = array_column($matches->all(), 'id');
    expect($ids)->toContain(Ico::class, \Stdnum\CZ\Vat::class)
        ->and($matches->all()[array_search(Ico::class, $ids, true)]->corroborations)->toBe([])
        ->and($matches->all()[array_search(\Stdnum\CZ\Vat::class, $ids, true)]->corroborations)->toBe([\Stdnum\Contract\Corroboration::Checksum]);
});

it('normalizes the entity shorthand without collapsing a Slovenian unit identity', function (): void {
    expect(class_exists(Maticna::class))->toBeTrue();
    $codec = new IdentifierCodec('si.maticna');
    expect($codec->parse('0000019')->compact())->toBe('0000019000')
        ->and($codec->parse('0000019001')->compact())->toBe('0000019001')
        ->and($codec->parse('0000019a01')->compact())->toBe('0000019A01');
});

it('advertises only the independently qualified Faker capabilities', function (): void {
    expect(class_exists(Registrikood::class))->toBeTrue()->and(class_exists(Ico::class))->toBeTrue()->and(class_exists(Maticna::class))->toBeTrue();
    expect(is_a(Registrikood::class, Fakeable::class, true))->toBeTrue()
        ->and(is_a(Ico::class, Fakeable::class, true))->toBeTrue()
        ->and(is_a(Maticna::class, Fakeable::class, true))->toBeTrue();
});
