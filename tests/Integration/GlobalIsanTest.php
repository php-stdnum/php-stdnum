<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Isan;
use Stdnum\Global\IsanFormat;
use Stdnum\Global\Visan;
use Stdnum\Global\VisanFormat;
use Stdnum\Global\VisanVersionKind;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers ISAN and V ISAN as separate global audiovisual work selections', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isan', 'global.visan');
    foreach (['global.isan' => Isan::class, 'global.visan' => Visan::class] as $id => $class) {
        $entry = Registry::resolve($id);
        expect($entry['class'])->toBe($class)->and($entry['iso'])->toBeNull()
            ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['audiovisual_work'])
            ->and(Registry::idFor($class))->toBe($id)->and(Registry::resolve($class))->toBe($entry)
            ->and(array_column(Scope::global()->resolve(), 'id'))->toContain($id)
            ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
            ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse();
        foreach (Kind::cases() as $kind) {
            expect(in_array($id, array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::AudiovisualWork);
        }
        foreach (Iso::cases() as $iso) {
            expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain($id);
        }
        foreach (Region::cases() as $region) {
            expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain($id);
        }
    }
});

it('preserves ISAN agency illustration zeros and both controls through the generic codec and presenter', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isan', 'global.visan');
    // ISAN User Guide v2.4 p9 illustrations, without an assignment or work existence claim.
    $presenter = new IdentifierPresenter();
    foreach ([
        ['global.isan', Isan::class, '000000003A8D0000Z', '0000-0000-3A8D-0000-Z', '0***************Z', IsanFormat::Separated, IsanFormat::Printed],
        ['global.visan', Visan::class, '000000003A8D0000Z000000006', '0000-0000-3A8D-0000-Z-0000-0000-6', '0************************6', VisanFormat::Separated, VisanFormat::Printed],
    ] as [$id, $class, $raw, $separated, $masked, $separatedFormat, $printedFormat]) {
        $codec = new IdentifierCodec($id);
        foreach ([$raw, $separated, 'ISAN '.$separated, strtolower($separated)] as $input) {
            $number = $codec->parse(" \t".$input."\r\n");
            expect($number::class)->toBe($class)->and($number->compact())->toBe($raw)
                ->and($codec->parse($number)::class)->toBe($class)
                ->and($presenter->present($number, 'masked'))->toBe($masked)
                ->and($presenter->present($number, 'canonical'))->toBe($raw)
                ->and($presenter->present($number, $separatedFormat))->toBe($separated)
                ->and($presenter->present($number, $printedFormat))->toBe('ISAN '.$separated)
                ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
                    'type' => $id, 'iso' => null, 'scheme' => 'global', 'kinds' => ['audiovisual_work'],
                ])
                ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"');
        }
        expect(fn () => $codec->parse(1234567890))->toThrow(InputTypeException::class);
        foreach (['isAssigned', 'isRegistered', 'exists', 'getTitle', 'getRightsOwner', 'getCopyright', 'getRegistrationAgency', 'getReleaseDate'] as $method) {
            expect(method_exists($class, $method))->toBeFalse();
        }
    }
});

it('keeps selected ISAN identities separate and treats zero version as explicit version information', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isan', 'global.visan');
    $work = Isan::parse('000000003A8D0000Z');
    $version = Visan::parse('000000003A8D0000Z000000006');
    expect($version->getIsan()->compact())->toBe($work->compact())
        ->and($version->getRoot())->toBe('000000003A8D')->and($version->getEpisode())->toBe('0000')
        ->and($version->getVersion())->toBe('00000000')
        ->and($version->getVersionKind())->toBe(VisanVersionKind::None);
    foreach (['global.isan' => $version, 'global.visan' => $work] as $id => $wrong) {
        expect(fn () => (new IdentifierCodec($id))->parse($wrong))->toThrow(InputTypeException::class);
    }
    foreach ([Scope::global(), Scope::everything(), Scope::kind(Kind::AudiovisualWork)] as $scope) {
        expect(array_column(iterator_to_array(Stdnum::detect($work->compact(), $scope)), 'id'))->toContain(Isan::class)->not->toContain(Visan::class);
        expect(array_column(iterator_to_array(Stdnum::detect($version->compact(), $scope)), 'id'))->toContain(Visan::class)->not->toContain(Isan::class);
    }
    expect(array_column(iterator_to_array(Stdnum::detect($work->compact(), Scope::kind(Kind::Recording))), 'id'))->toBe([]);
});
