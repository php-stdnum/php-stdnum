<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\IN\Gstin;
use Stdnum\IN\Pan;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\MX\Rfc;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers Indian PAN GSTIN and Mexican RFC as independent selected identities', function (): void {
    foreach ([['in.pan', Pan::class, 'IN', Kind::Tax], ['in.gstin', Gstin::class, 'IN', Kind::Vat], ['mx.rfc', Rfc::class, 'MX', Kind::Tax]] as [$id, $class, $iso, $kind]) {
        expect(class_exists($class))->toBeTrue();
        $entry = Registry::resolve($id);
        expect($entry['class'])->toBe($class)->and($entry['iso'])->toBe($iso)
            ->and($entry['kind'])->toBe($kind->value)->and(Registry::idFor($class))->toBe($id)
            ->and(Registry::resolve($class))->toBe($entry)
            ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
            ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse()
            ->and(is_a($class, Fakeable::class, true))->toBeTrue()
            ->and(array_column(Scope::kind($kind)->resolve(), 'class'))->toContain($class);
    }
    expect(array_column(Scope::country(Iso::IN)->resolve(), 'class'))->toBe([\Stdnum\IN\Aadhaar::class, \Stdnum\IN\Cin::class, \Stdnum\IN\Din::class, \Stdnum\IN\Epic::class, Gstin::class, \Stdnum\IN\Ifsc::class, \Stdnum\IN\Llpin::class, Pan::class, \Stdnum\IN\Passport::class, \Stdnum\IN\Pin::class, \Stdnum\IN\Tan::class, \Stdnum\IN\Udyam::class]);
});

it('preserves significant text and complete masks through the selected codecs', function (): void {
    // PAN is synthetic; Gujarat's GSTIN and SAT's RFC are expressly illustrative.
    foreach ([['in.pan', 'AAAPA0001A'], ['in.gstin', '22AAAAA0000A1Z5'], ['mx.rfc', 'XAXX010101000']] as [$id, $raw]) {
        $codec = new IdentifierCodec($id);
        $number = $codec->parse($raw);
        $presenter = new IdentifierPresenter();
        expect($number->compact())->toBe($raw)->and($codec->parse($number)->compact())->toBe($raw)
            ->and($presenter->present($number, 'masked'))->toBe(str_repeat('*', strlen($raw)))
            ->and($presenter->present($number, 'canonical'))->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($raw, JSON_THROW_ON_ERROR));
    }
});

it('does not promote PAN GSTIN or RFC text overlap to shared identifier identity', function (): void {
    $pan = Pan::parse('AAAPA0001A');
    $gstin = Gstin::parse('22AAAAA0000A1Z5');
    $rfc = Rfc::parse('XAXX010101000');
    foreach ([['in.pan', $gstin], ['in.gstin', $pan], ['mx.rfc', $pan], ['in.pan', $rfc]] as [$id, $number]) {
        try {
            (new IdentifierCodec($id))->parse($number);
            test()->fail('Selected codecs must retain the identifier identity.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')
                ->and($error->getMessage())->not->toContain($number->compact());
        }
    }
    expect(Pan::isValid($gstin->compact()))->toBeFalse()
        ->and(Gstin::isValid($pan->compact()))->toBeFalse();
});

it('detects Indian and Mexican shapes only within explicitly selected national scopes', function (): void {
    foreach ([['AAAPA0001A', Iso::IN, Pan::class], ['22AAAAA0000A1Z5', Iso::IN, Gstin::class], ['XAXX010101000', Iso::MX, Rfc::class]] as [$raw, $iso, $class]) {
        $selected = Stdnum::detect($raw, Scope::country($iso));
        expect(array_column($selected->all(), 'id'))->toBe([$class])
            ->and($selected->best()?->parsed?->compact())->toBe($raw);
    }
});

it('preserves EORI and device or payment candidates when national envelopes collide', function (): void {
    foreach ([
        'DEB00010100A' => [\Stdnum\EU\Eori::class, Rfc::class],
        '000000000000000' => [
            \Stdnum\Global\Imei::class,
            \Stdnum\Global\PaymentCardPan::class,
            \Stdnum\AE\EmiratesId::class,
            \Stdnum\AE\Trn::class,
            \Stdnum\BH\Vat::class,
            \Stdnum\BO\Ci::class,
            \Stdnum\CR\Cpj::class,
            \Stdnum\DZ\Nif::class,
            \Stdnum\GT\Passport::class,
            \Stdnum\Global\Imsi::class,
            \Stdnum\ID\Npwp::class,
            Gstin::class,
            \Stdnum\MA\Ice::class,
            \Stdnum\NG\Rc::class,
            \Stdnum\NZ\BankAccount::class,
            \Stdnum\SM\Coe::class,
        ],
    ] as $raw => $expected) {
        $candidates = Stdnum::detect($raw, Scope::everything());
        expect(array_column($candidates->all(), 'id'))->toBe($expected)
            ->and($candidates->isAmbiguous())->toBeTrue()
            ->and($candidates->best())->toBeNull();
    }
});
