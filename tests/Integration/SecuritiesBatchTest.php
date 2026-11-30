<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\DE\Wkn;
use Stdnum\Detection\Scope;
use Stdnum\Global\Cusip;
use Stdnum\Global\Figi;
use Stdnum\Global\Isin;
use Stdnum\Global\Sedol;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;

it('registers three distinct securities contracts and preserves explicit geographic scopes', function (): void {
    // Issuer-published illustrations, each checked only at its own identifier boundary.
    foreach ([
        ['global.cusip', Cusip::class, '837649128', null, [Corroboration::Checksum]],
        ['de.wkn', Wkn::class, 'PAG911', 'DE', []],
        ['global.figi', Figi::class, 'BBG000BLNQ16', null, [Corroboration::Checksum]],
    ] as [$id, $class, $raw, $iso, $evidence]) {
        expect(class_exists($class))->toBeTrue();
        $entry = Registry::resolve($id);
        expect($entry['class'])->toBe($class)->and($entry['iso'])->toBe($iso)
            ->and($entry['kind'])->toBe('security')->and(Registry::idFor($class))->toBe($id)
            ->and($class::corroboration())->toBe($evidence);
        foreach ([Scope::kind(Kind::Security), Scope::everything(), $iso === null ? Scope::global() : Scope::country(Iso::DE)] as $scope) {
            $matches = array_values(array_filter(Stdnum::detect($raw, $scope)->all(), static fn ($candidate): bool => $candidate->id === $class));
            expect($matches)->toHaveCount(1)->and($matches[0]->parsed?->compact())->toBe($raw)
                ->and($matches[0]->corroborations)->toBe($evidence);
        }
        expect(in_array($id, array_column(Scope::global()->resolve(), 'id'), true))->toBe($iso === null)
            ->and(in_array($id, array_column(Scope::country(Iso::DE)->resolve(), 'id'), true))->toBe($iso === 'DE');
    }
});

it('preserves canonical securities text and masks every character through the generic boundary', function (): void {
    $presenter = new IdentifierPresenter();
    foreach ([['global.cusip', '000000000'], ['de.wkn', '000000'], ['global.figi', 'BBG000BLNQ16']] as [$id, $raw]) {
        expect(Registry::resolve($id))->not->toBeNull();
        $codec = new IdentifierCodec($id);
        $number = $codec->parse($raw);
        expect($number->compact())->toBe($raw)->and($codec->parse($number)->compact())->toBe($raw)
            ->and($presenter->present($number, 'masked'))->toBe(str_repeat('*', strlen($raw)))
            ->and($presenter->present($number, 'canonical'))->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"');
        foreach ([$raw.'X', strtolower('X').$raw, "\n".$raw] as $bad) {
            expect($codec->check($bad))->not->toBeNull();
        }
    }
});

it('keeps CUSIP WKN FIGI ISIN and SEDOL objects distinct without automatic conversions', function (): void {
    $rows = [
        'global.cusip' => [Cusip::class, '837649128'],
        'de.wkn' => [Wkn::class, 'PAG911'],
        'global.figi' => [Figi::class, 'BBG000BLNQ16'],
        'global.isin' => [Isin::class, 'DE0001234565'],
        'global.sedol' => [Sedol::class, 'B1F3M59'],
    ];
    foreach ($rows as [$class]) {
        expect(class_exists($class))->toBeTrue();
    }
    foreach ($rows as $id => [$class, $raw]) {
        $codec = new IdentifierCodec($id);
        foreach ($rows as $other => [$otherClass, $otherRaw]) {
            if ($other === $id) {
                continue;
            }
            try {
                $codec->parse($otherClass::parse($otherRaw));
                test()->fail('A selected securities type must reject an object of another registered type.');
            } catch (InputTypeException $error) {
                expect($error->reason)->toBe('wrong_identifier_type')
                    ->and($error->getMessage())->not->toContain($otherRaw)
                    ->and($error->getPrevious())->toBeNull();
            }
        }
    }
});

it('reports securities collisions without inventing evidence or changing the existing ranking rules', function (): void {
    // Independently constructed FIGI prefix fixture; its expanded ISIN control also passes.
    $shared = Stdnum::detect('PWG000000006', Scope::kind(Kind::Security));
    expect(array_column($shared->all(), 'id'))->toBe([Figi::class, Isin::class])
        ->and($shared->isAmbiguous())->toBeTrue()->and($shared->best())->toBeNull();
    foreach ($shared->all() as $candidate) {
        expect($candidate->corroborations)->toBe([Corroboration::Checksum]);
    }
    // Six zeroes meet both the CAS control and the base-32 AIC control.
    $short = Stdnum::detect('000000', Scope::everything());
    expect(array_column($short->all(), 'id'))->toBe([\Stdnum\Global\CasRn::class, \Stdnum\IT\Aic::class, \Stdnum\PY\CodigoPostal::class, \Stdnum\AR\Dni::class, \Stdnum\AU\Bsb::class, \Stdnum\BO\Ci::class, \Stdnum\BY\Postcode::class, \Stdnum\BZ\Tin::class, \Stdnum\CN\PostalCode::class, \Stdnum\CO\CodigoPostal::class, \Stdnum\CO\Nit::class, \Stdnum\CO\Nuip::class, Wkn::class, \Stdnum\FJ\Passport::class, \Stdnum\FO\Vn::class, \Stdnum\GB\CompanyNumber::class, \Stdnum\GB\SortCode::class, \Stdnum\GD\Tin::class, \Stdnum\GT\Nit::class, \Stdnum\Global\Imsi::class, \Stdnum\IE\CroCompanyNumber::class, \Stdnum\IS\Vsk::class, \Stdnum\KG\Postcode::class, \Stdnum\KH\PostalCode::class, \Stdnum\KZ\Postcode::class, \Stdnum\LI\Peid::class, \Stdnum\NG\Postcode::class, \Stdnum\NG\Rc::class, \Stdnum\PY\Ruc::class, \Stdnum\RO\CodPostal::class, \Stdnum\RS\Pak::class, \Stdnum\RU\Postcode::class, \Stdnum\SG\PostalCode::class, \Stdnum\SK\Ico::class, \Stdnum\SM\Coe::class, \Stdnum\SN\Passport::class, \Stdnum\TJ\Postcode::class, \Stdnum\TM\Postcode::class, \Stdnum\TT\Passport::class, \Stdnum\TT\PostalCode::class, \Stdnum\TW\ZipCode::class])
        ->and($short->isAmbiguous())->toBeTrue()->and($short->best())->toBeNull();
    foreach ($short->all() as $candidate) {
        expect($candidate->corroborations)->toBe(match ($candidate->id) {
            \Stdnum\Global\CasRn::class, \Stdnum\IT\Aic::class => [Corroboration::Checksum],
            \Stdnum\PY\CodigoPostal::class => [Corroboration::RegionTable],
            default => [],
        });
    }
    expect(array_column(Stdnum::detect('B1F3M59', Scope::kind(Kind::Security))->all(), 'id'))->toBe([Sedol::class])
        ->and(array_column(Stdnum::detect('DE0001234565', Scope::kind(Kind::Security))->all(), 'id'))->toBe([Isin::class]);
    $numeric = array_column(Stdnum::detect('000000000', Scope::everything())->all(), 'id');
    expect($numeric)->toContain(Cusip::class, \Stdnum\US\Rtn::class, \Stdnum\FR\Siren::class)
        ->and(Cusip::isValid('US8376491286'))->toBeFalse();
});
