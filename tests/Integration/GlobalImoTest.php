<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\GB\CompanyNumber;
use Stdnum\Global\Imo;
use Stdnum\Global\ImoFormat;
use Stdnum\Global\Imsi;
use Stdnum\Global\Iso6346;
use Stdnum\Global\Sedol;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Verification\ExistenceVerifiable;

it('registers only the IMO ship identity globally in Object scopes', function (): void {
    expect(class_exists(Imo::class))->toBeTrue();
    $entry = Registry::resolve('global.imo');
    expect($entry['class'])->toBe(Imo::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['object'])
        ->and(Registry::resolve(Imo::class))->toBe($entry)
        ->and(Registry::idFor(Imo::class))->toBe('global.imo')
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.imo')
        ->and(is_a(Imo::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Imo::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.imo', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Object);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.imo');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.imo');
    }
});

it('uses the Revenue BR7040 worked ship number through typed codecs and masked HTTP presentation', function (): void {
    expect(class_exists(Imo::class))->toBeTrue();
    // Revenue AIS Business Rules v3.09, BR7040, p34: 49+36+25+16+9+4=139, control9.
    $codec = new IdentifierCodec('global.imo');
    $value = $codec->parse('IMO 7654329');
    $presenter = new IdentifierPresenter();
    expect($value)->toBeInstanceOf(Imo::class)->and($value->compact())->toBe('7654329')
        ->and($codec->parse($value)->compact())->toBe('7654329')
        ->and($presenter->present($value, 'masked'))->toBe('*******')
        ->and($presenter->present($value, 'canonical'))->toBe('7654329')
        ->and($presenter->present($value, ImoFormat::Printed))->toBe('IMO 7654329')
        ->and($presenter->metadata($value, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'global.imo', 'iso' => null, 'scheme' => 'global', 'kinds' => ['object'],
        ]);
    expect(fn () => $codec->parse(7654329))->toThrow(InputTypeException::class)
        ->and($codec->check('7654320'))->not->toBeNull();
    // An independent zero-body structural witness does not establish any actual ship assignment.
    expect($codec->parse('imo0000000')->compact())->toBe('0000000');
});

it('retains exact codec identities and excludes company owner radio and inland envelopes', function (): void {
    expect(class_exists(Imo::class))->toBeTrue();
    $ship = Imo::parse('7654329');
    $container = Iso6346::parse('BICU1234565');
    $company = CompanyNumber::parse('7654329');
    foreach ([['global.imo', $container], ['global.imo', $company], ['global.iso6346', $ship], ['gb.company_number', $ship]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('A selected codec must retain its exact identifier identity.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($wrong->compact());
        }
    }
    foreach (['IMO Company 7654329', 'IMO Registered Owner 7654329', 'MMSI 765432900', 'ENI 07654329', '07654329'] as $wrong) {
        expect((new IdentifierCodec('global.imo'))->check($wrong))->not->toBeNull();
    }
});

it('preserves company candidates and broad jurisdiction ambiguity despite ship checksum evidence', function (): void {
    expect(class_exists(Imo::class))->toBeTrue();
    $detector = new Detector();
    foreach (['7654329', '0000000'] as $raw) {
        $objects = $detector->detect($raw, Scope::kind(Kind::Object));
        $objectLeaders = $raw === '0000000' ? [\Stdnum\Global\CasRn::class, Imo::class] : [Imo::class];
        expect(array_column($objects->all(), 'id'))->toBe([...$objectLeaders, Imsi::class])
            ->and(array_column($objects->top(), 'id'))->toBe($objectLeaders)
            ->and($objects->best()?->id)->toBe(count($objectLeaders) === 1 ? Imo::class : null);
        // The zero body also satisfies the independent CAS and legacy SEDOL
        // controls. The tied schemes each retain their own candidate.
        $top = $raw === '0000000' ? [\Stdnum\Global\CasRn::class, Imo::class, Sedol::class] : [Imo::class];
        $global = $detector->detect($raw, Scope::global());
        expect(array_column($global->top(), 'id'))->toBe($top)
            ->and($global->best()?->id)->toBe(count($top) === 1 ? Imo::class : null)
            ->and($global->isAmbiguous())->toBe(count($top) > 1);
        $before = $detector->detect($raw, Scope::country(Iso::GB))->all();
        $after = $detector->detect($raw, Scope::everything());
        $broadTop = $raw === '0000000' ? $top : [\Stdnum\CV\CodigoPostal::class, ...$top, \Stdnum\NP\PostalCode::class];
        expect($before)->toHaveCount(1)->and($before[0]->id)->toBe(CompanyNumber::class)
            ->and(array_column($after->all(), 'id'))->toBe([...$broadTop, \Stdnum\AD\Passport::class, \Stdnum\AR\Dni::class, \Stdnum\AW\Persoonsnummer::class, \Stdnum\AZ\Fin::class, \Stdnum\BO\Ci::class, \Stdnum\CD\CodePostal::class, \Stdnum\CL\CodigoPostal::class, \Stdnum\CO\Nit::class, \Stdnum\CO\Nuip::class, \Stdnum\CZ\Passport::class, \Stdnum\DZ\Passport::class, \Stdnum\EG\Postcode::class, \Stdnum\FJ\Passport::class, CompanyNumber::class, \Stdnum\GT\Nit::class, \Stdnum\GY\Postcode::class, Imsi::class, \Stdnum\IE\CroCompanyNumber::class, \Stdnum\IL\Mikud::class, \Stdnum\JP\Postcode::class, \Stdnum\LI\Peid::class, \Stdnum\LU\Passport::class, \Stdnum\MM\Postcode::class, \Stdnum\MT\Passport::class, \Stdnum\MZ\Bi::class, \Stdnum\NG\Rc::class, \Stdnum\PK\Ntn::class, ...($raw === '0000000' ? [] : [\Stdnum\PT\CodigoPostal::class, \Stdnum\PY\Cedula::class]), \Stdnum\PY\Ruc::class, ...($raw === '0000000' ? [\Stdnum\SM\Coe::class] : []), \Stdnum\SN\Ninea::class, \Stdnum\TT\Bir::class])
            ->and($after->best())->toBeNull()->and($after->isAmbiguous())->toBeTrue()
            ->and(array_column($after->top(), 'id'))->toBe($broadTop)
            ->and($after->top()[0]->corroborations)->toBe([$raw === '0000000' ? Corroboration::Checksum : Corroboration::RegionTable]);
        foreach ([\Stdnum\LU\Passport::class => Iso::LU, \Stdnum\CZ\Passport::class => Iso::CZ, \Stdnum\MT\Passport::class => Iso::MT] as $class => $iso) {
            $passports = array_values(array_filter($after->all(), static fn ($candidate): bool => $candidate->id === $class));
            expect($passports)->toHaveCount(1)->and($passports[0]->corroborations)->toBe([])
                ->and($passports[0]->iso)->toBe($iso)->and($passports[0]->parsed?->compact())->toBe($raw)
                ->and(json_encode($passports[0], JSON_THROW_ON_ERROR))->toContain($raw);
        }
        $old = array_values(array_filter($after->all(), static fn ($candidate): bool => ! in_array($candidate->id, [\Stdnum\CD\CodePostal::class, \Stdnum\CV\CodigoPostal::class, \Stdnum\GY\Postcode::class, \Stdnum\NP\PostalCode::class, \Stdnum\Global\CasRn::class, Imo::class, Imsi::class, Sedol::class, \Stdnum\AD\Passport::class, \Stdnum\AR\Dni::class, \Stdnum\AW\Persoonsnummer::class, \Stdnum\AZ\Fin::class, \Stdnum\BO\Ci::class, \Stdnum\CL\CodigoPostal::class, \Stdnum\PT\CodigoPostal::class, \Stdnum\PY\Cedula::class, \Stdnum\CO\Nit::class, \Stdnum\CO\Nuip::class, \Stdnum\CZ\Passport::class, \Stdnum\DZ\Passport::class, \Stdnum\EG\Postcode::class, \Stdnum\FJ\Passport::class, \Stdnum\IE\CroCompanyNumber::class, \Stdnum\IL\Mikud::class, \Stdnum\JP\Postcode::class, \Stdnum\LI\Peid::class, \Stdnum\LU\Passport::class, \Stdnum\MM\Postcode::class, \Stdnum\MT\Passport::class, \Stdnum\MZ\Bi::class, \Stdnum\NG\Rc::class, \Stdnum\PK\Ntn::class, \Stdnum\PY\Ruc::class, \Stdnum\GT\Nit::class, \Stdnum\SM\Coe::class, \Stdnum\SN\Ninea::class, \Stdnum\TT\Bir::class], true)));
        expect(array_column($old, 'id'))->toBe(array_column($before, 'id'));
        foreach ($old as $index => $candidate) {
            expect($candidate->name)->toBe($before[$index]->name)
                ->and($candidate->iso)->toBe($before[$index]->iso)
                ->and($candidate->kind)->toBe($before[$index]->kind)
                ->and($candidate->kinds)->toBe($before[$index]->kinds)
                ->and($candidate->corroborations)->toBe($before[$index]->corroborations)
                ->and($candidate->scheme())->toBe($before[$index]->scheme())
                ->and($candidate->parsed?->compact())->toBe($before[$index]->parsed?->compact());
        }
    }
});
