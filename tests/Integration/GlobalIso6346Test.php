<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\EU\Eori;
use Stdnum\Global\Bic;
use Stdnum\Global\Iso6346;
use Stdnum\Global\Iso6346Format;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Verification\ExistenceVerifiable;

it('registers the container identifier globally in Object scopes without a national owner inference', function (): void {
    expect(class_exists(Iso6346::class))->toBeTrue();
    $entry = Registry::resolve('global.iso6346');
    expect($entry['class'])->toBe(Iso6346::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['object'])
        ->and(Registry::resolve(Iso6346::class))->toBe($entry)
        ->and(Registry::idFor(Iso6346::class))->toBe('global.iso6346')
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.iso6346')
        ->and(is_a(Iso6346::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Iso6346::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.iso6346', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Object);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.iso6346');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.iso6346');
    }
});

it('uses the BIC container illustration through typed codecs and masked HTTP presentation', function (): void {
    expect(class_exists(Iso6346::class))->toBeTrue();
    // BIC's identification-number figure: BIC/U/123456/5, not a banking BIC.
    $codec = new IdentifierCodec('global.iso6346');
    $value = $codec->parse('BICU 123456 5');
    $presenter = new IdentifierPresenter();
    expect($value)->toBeInstanceOf(Iso6346::class)->and($value->compact())->toBe('BICU1234565')
        ->and($codec->parse($value)->compact())->toBe('BICU1234565')
        ->and($presenter->present($value, 'masked'))->toBe('***********')
        ->and($presenter->present($value, 'canonical'))->toBe('BICU1234565')
        ->and($presenter->present($value, Iso6346Format::Separated))->toBe('BICU 123456 5')
        ->and($presenter->metadata($value, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'global.iso6346', 'iso' => null, 'scheme' => 'global', 'kinds' => ['object'],
        ]);
    expect(fn () => $codec->parse(0))->toThrow(InputTypeException::class);
});

it('keeps container owner codes separate from banking BIC codecs', function (): void {
    expect(class_exists(Iso6346::class))->toBeTrue();
    $container = Iso6346::parse('BICU1234565');
    $bank = Bic::parse('ABCDBE22');
    foreach ([['global.iso6346', $bank], ['global.bic', $container]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('A selected codec must retain its exact identifier identity.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($wrong->compact());
        }
    }
    expect(Bic::isValid('BICU1234565'))->toBeFalse()->and(Iso6346::isValid('ABCDBE22'))->toBeFalse();
});

it('preserves EORI candidates and broad jurisdiction ambiguity despite container checksum evidence', function (): void {
    expect(class_exists(Iso6346::class))->toBeTrue();
    // Independent ISO sum: D14 + E15*2 + A10*4 + U32*8 =340, remainder10/control0.
    // DE + AU0000000 separately meets the existing EORI transport grammar.
    $raw = 'DEAU0000000';
    $detector = new Detector();
    foreach ([Scope::global(), Scope::kind(Kind::Object)] as $scope) {
        expect($detector->detect($raw, $scope)->best()?->id)->toBe(Iso6346::class);
    }
    $before = $detector->detect($raw, Scope::kind(Kind::Customs))->all();
    $after = $detector->detect($raw, Scope::everything());
    expect($before)->toHaveCount(1)->and(array_column($after->all(), 'id'))->toContain(Eori::class, Iso6346::class)
        ->and($after->best())->toBeNull()->and($after->isAmbiguous())->toBeTrue()
        ->and(array_column($after->top(), 'id'))->toBe([Iso6346::class]);
    $old = array_values(array_filter($after->all(), static fn ($candidate): bool => $candidate->id === Eori::class));
    expect($old)->toHaveCount(1)->and($old[0]->name)->toBe($before[0]->name)
        ->and($old[0]->iso)->toBe($before[0]->iso)->and($old[0]->kind)->toBe($before[0]->kind)
        ->and($old[0]->kinds)->toBe($before[0]->kinds)->and($old[0]->corroborations)->toBe($before[0]->corroborations)
        ->and($old[0]->scheme())->toBe($before[0]->scheme())->and($old[0]->parsed?->compact())->toBe($raw)
        ->and($after->top()[0]->corroborations)->toBe([Corroboration::Checksum]);
});
