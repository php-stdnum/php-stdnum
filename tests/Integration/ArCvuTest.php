<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Cbu;
use Stdnum\AR\Cvu;
use Stdnum\AR\CvuFormat;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers CVU separately under Argentina and Bank with local checksum evidence', function (): void {
    expect(class_exists(Cvu::class))->toBeTrue();
    $entry = Registry::resolve('ar.cvu');
    expect($entry['class'])->toBe(Cvu::class)->and($entry['iso'])->toBe('AR')
        ->and(Registry::resolve(Cvu::class))->toBe($entry)
        ->and(Registry::idFor(Cvu::class))->toBe('ar.cvu')
        ->and(Registry::kindsOf($entry))->toBe(['bank'])
        ->and(is_a(Cvu::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Cvu::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('ar.cvu', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Bank);
    }
    expect(array_column(Scope::country(Iso::AR)->resolve(), 'id'))->toBe(['ar.cbu', 'ar.cpa', 'ar.cuit', 'ar.cvu', 'ar.dni', 'ar.passport']);
    // Independently constructed zero bodies have zero MOD10 controls; no issued account is asserted.
    foreach ([Scope::country(Iso::AR), Scope::kind(Kind::Bank), Scope::everything()] as $scope) {
        $candidates = Stdnum::detect(str_repeat('0', 22), $scope)->all();
        $matching = array_values(array_filter($candidates, static fn ($candidate): bool => $candidate->id === Cvu::class));
        expect($matching)->toHaveCount(1)
            ->and($matching[0]->iso)->toBe(Iso::AR)
            ->and($matching[0]->kinds)->toBe([Kind::Bank])
            ->and($matching[0]->corroborations)->toBe([Corroboration::Checksum])
            ->and($matching[0]->parsed?->compact())->toBe(str_repeat('0', 22))
            ->and(array_column($candidates, 'id'))->not->toContain(Cbu::class);
    }
    foreach ([Scope::country(Iso::MX), Scope::country(Iso::US), Scope::global(), Scope::of(Kind::Bank, Region::EU)] as $scope) {
        expect(array_column(Stdnum::detect(str_repeat('0', 22), $scope)->all(), 'id'))->not->toContain(Cvu::class);
    }
});

it('preserves every CVU zero in codecs and fully masks HTTP presentation', function (): void {
    expect(class_exists(Cvu::class))->toBeTrue();
    $raw = str_repeat('0', 22);
    $codec = new IdentifierCodec('ar.cvu');
    $number = $codec->parse($raw);
    $presenter = new IdentifierPresenter();
    expect($number)->toBeInstanceOf(Cvu::class)->and($number->compact())->toBe($raw)
        ->and($codec->parse($number)->compact())->toBe($raw)
        ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
        ->and($presenter->present($number, 'masked'))->toBe(str_repeat('*', 22))
        ->and($presenter->present($number, CvuFormat::Masked))->toBe(str_repeat('*', 22))
        ->and($presenter->present($number, 'canonical'))->toBe($raw)
        ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'ar.cvu', 'iso' => 'AR', 'scheme' => null, 'kinds' => ['bank'],
        ]);
    expect($codec->check(substr_replace($raw, '1', 7, 1)))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check(substr_replace($raw, '1', 21, 1)))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check(substr_replace($raw, '1', 8, 1)))->toBe(GenericInvalidReason::InvalidComponent)
        ->and($codec->check(' '.$raw))->toBe(GenericInvalidReason::InvalidFormat);
});

it('keeps checksum compatible CBU and CVU distinct at every selected type boundary', function (): void {
    expect(class_exists(Cvu::class))->toBeTrue();
    $cbu = Cbu::parse('0110138202011100377664'); // BCRA published CBU illustration.
    $cvu = Cvu::parse(str_repeat('0', 22)); // Constructed structure, not a published specimen.
    expect(Cvu::check($cbu->compact()))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Cbu::check($cvu->compact()))->toBe(GenericInvalidReason::InvalidComponent);
    foreach ([['ar.cvu', $cbu], ['ar.cbu', $cvu]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('The codec must retain the selected identifier type.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($wrong->compact());
        }
    }
    expect(fn () => (new IdentifierCodec('ar.cvu'))->parse(0))->toThrow(InputTypeException::class);
    foreach ([Scope::country(Iso::AR), Scope::kind(Kind::Bank), Scope::everything()] as $scope) {
        $ids = array_column(Stdnum::detect($cbu->compact(), $scope)->all(), 'id');
        expect($ids)->toContain(Cbu::class)->not->toContain(Cvu::class);
    }
});
