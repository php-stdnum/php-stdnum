<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Imei;
use Stdnum\Global\ImeiFormat;
use Stdnum\Global\Imeisv;
use Stdnum\Global\ImeisvFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Verification\ExistenceVerifiable;

it('registers two independent global device identities in Object scope', function (): void {
    foreach (['global.imei' => Imei::class, 'global.imeisv' => Imeisv::class] as $id => $class) {
        expect(class_exists($class))->toBeTrue();
        $entry = Registry::resolve($id);
        expect($entry['class'])->toBe($class)->and($entry['iso'])->toBeNull()
            ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['object'])
            ->and(Registry::resolve($class))->toBe($entry)
            ->and(Registry::idFor($class))->toBe($id)
            ->and(array_column(Scope::global()->resolve(), 'id'))->toContain($id)
            ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
            ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse();
        foreach (Kind::cases() as $kind) {
            expect(in_array($id, array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Object);
        }
        foreach (Iso::cases() as $iso) {
            expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain($id);
        }
        foreach (Region::cases() as $region) {
            expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain($id);
        }
    }
});

it('preserves all device digits while generic HTTP presentation masks the complete identifier', function (string $id, string $class, string $canonical, string $formatClass): void {
    expect(class_exists($class))->toBeTrue();
    $codec = new IdentifierCodec($id);
    $presenter = new IdentifierPresenter();
    $value = $codec->parse(" \t".$canonical."\r\n");
    expect($value::class)->toBe($class)->and($value->compact())->toBe($canonical)
        ->and($codec->parse($value)::class)->toBe($class)
        ->and($codec->parse($value)->compact())->toBe($canonical)
        ->and($presenter->present($value, 'masked'))->toBe(str_repeat('*', strlen($canonical)))
        ->and($presenter->present($value, 'canonical'))->toBe($canonical)
        ->and($presenter->present($value, $formatClass::Raw))->toBe($canonical)
        ->and($presenter->metadata($value, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => $id, 'iso' => null, 'scheme' => 'global', 'kinds' => ['object'],
        ]);
    expect(fn () => $codec->parse(0))->toThrow(InputTypeException::class);
})->with([
    // Independent decimal zero bodies, not an assigned or reserved test-device claim.
    ['global.imei', Imei::class, '000000000000000', ImeiFormat::class],
    ['global.imeisv', Imeisv::class, '0000000000000000', ImeisvFormat::class],
]);

it('requires explicit checked IMEI and IMEISV codec selection without cross-type coercion', function (): void {
    expect(class_exists(Imei::class))->toBeTrue()->and(class_exists(Imeisv::class))->toBeTrue();
    $imei = Imei::parse('000000000000000');
    $imeisv = Imeisv::parse('0000000000000000');
    foreach ([['global.imei', $imeisv], ['global.imeisv', $imei]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('Device identifier codecs require an exact selected identity.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')
                ->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($wrong->compact());
        }
    }
    // Annex B checksum is7; a transmitted spare0 cannot be reinterpreted as CD0.
    expect((new IdentifierCodec('global.imei'))->check('260531793113830'))->not->toBeNull();
    // SVN99 is structurally accepted; integration does not infer issuance eligibility.
    expect((new IdentifierCodec('global.imeisv'))->parse('2605317931138399')->compact())->toBe('2605317931138399');
});

it('ranks checksum corroboration above IMEISV syntax without resolving an ISNI ORCID tie', function (): void {
    expect(class_exists(Imeisv::class))->toBeTrue();
    // Independently constructed ISNI/ORCID zero body has control1. IMEISV
    // reads its final01 as SVN; that syntactic overlap adds no checksum evidence.
    $canonical = '0000000000000001';
    $detector = new Stdnum\Detection\Detector();
    foreach ([Scope::global(), Scope::everything()] as $scope) {
        $list = $detector->detect($canonical, $scope);
        $ids = array_column($list->all(), 'id');
        $selected = array_values(array_filter($list->all(), static fn (Stdnum\Detection\Candidate $candidate): bool => in_array($candidate->id, [Stdnum\Global\Isni::class, Stdnum\Global\Orcid::class, Imeisv::class], true)));
        expect(array_column($selected, 'id'))->toBe([Stdnum\Global\Isni::class, Stdnum\Global\Orcid::class, Imeisv::class])
            ->and(array_column($list->top(), 'id'))->toBe([Stdnum\Global\Isni::class, Stdnum\Global\Orcid::class])
            ->and($list->best())->toBeNull()->and($list->isAmbiguous())->toBeTrue()
            ->and(array_search(Stdnum\Global\Isni::class, $ids, true))->toBeLessThan(array_search(Imeisv::class, $ids, true))
            ->and(array_search(Stdnum\Global\Orcid::class, $ids, true))->toBeLessThan(array_search(Imeisv::class, $ids, true));
        foreach (array_slice($selected, 0, 2) as $old) {
            expect($old->corroborations)->toBe([Stdnum\Contract\Corroboration::Checksum])
                ->and($old->confidence())->toBe(1)->and($old->parsed?->compact())->toBe($canonical);
        }
        $device = $selected[2];
        expect($device->corroborations)->toBe([])->and($device->confidence())->toBe(0)
            ->and($device->iso)->toBeNull()->and($device->scheme())->toBe(Stdnum\Scheme::Global)
            ->and($device->kind)->toBe(Kind::Object)->and($device->kinds)->toBe([Kind::Object])
            ->and($device->matchedFacet)->toBeNull()->and($device->parsed)->toBeInstanceOf(Imeisv::class)
            ->and($device->parsed?->compact())->toBe($canonical);
    }
    $device = $detector->detect($canonical, Scope::kind(Kind::Object));
    expect(array_column($device->all(), 'id'))->toBe([Imeisv::class])
        ->and($device->isAmbiguous())->toBeFalse()->and($device->best()?->id)->toBe(Imeisv::class);
});
