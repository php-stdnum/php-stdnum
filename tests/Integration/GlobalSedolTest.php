<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Isin;
use Stdnum\Global\Sedol;
use Stdnum\Global\SedolFormat;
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

it('registers SEDOL as a global security identifier with local checksum evidence', function (): void {
    expect(class_exists(Sedol::class))->toBeTrue();
    $entry = Registry::resolve('global.sedol');
    expect($entry)->toBe([
        'class' => Sedol::class, 'iso' => null, 'scheme' => 'global', 'kind' => 'security',
        'name' => 'Stock Exchange Daily Official List number', 'localName' => null,
        'abbreviation' => 'SEDOL', 'id' => 'global.sedol',
    ])->and(Registry::resolve(Sedol::class))->toBe($entry)
        ->and(Registry::idFor(Sedol::class))->toBe('global.sedol')
        ->and(is_a(Sedol::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Sedol::class, ExistenceVerifiable::class, true))->toBeFalse();
    // LSEG v8.9 section9.3: body161 plus control9 equals170.
    foreach ([Scope::global(), Scope::kind(Kind::Security), Scope::everything()] as $scope) {
        $matches = array_values(array_filter(Stdnum::detect('B1F3M59', $scope)->all(), static fn ($candidate): bool => $candidate->id === Sedol::class));
        expect($matches)->toHaveCount(1);
        expect($matches[0]->iso)->toBeNull()->and($matches[0]->scheme())->toBe(Scheme::Global)
            ->and($matches[0]->kinds)->toBe([Kind::Security])
            ->and($matches[0]->corroborations)->toBe([Corroboration::Checksum])
            ->and($matches[0]->parsed?->compact())->toBe('B1F3M59');
    }
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.sedol', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Security);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.sedol');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.sedol');
    }
    expect(array_column(Stdnum::detect('B1H54P6', Scope::global())->all(), 'id'))->not->toContain(Sedol::class);
});

it('preserves the complete SEDOL text through codecs and masks every character', function (): void {
    expect(class_exists(Sedol::class))->toBeTrue();
    $codec = new IdentifierCodec('global.sedol');
    $presenter = new IdentifierPresenter();
    // LSEG v8.9 section9.4 illustration; numeric zero body is independently synthetic.
    foreach (['B123456', '0000000'] as $raw) {
        $number = $codec->parse($raw);
        expect($number)->toBeInstanceOf(Sedol::class)->and($number->compact())->toBe($raw)
            ->and($codec->parse($number)->compact())->toBe($raw)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and($presenter->present($number, 'masked'))->toBe('*******')
            ->and($presenter->present($number, SedolFormat::Masked))->toBe('*******')
            ->and($presenter->present($number, 'canonical'))->toBe($raw)
            ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
                'type' => 'global.sedol', 'iso' => null, 'scheme' => 'global', 'kinds' => ['security'],
            ]);
    }
    expect($codec->check('B1H54P6'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check('b1f3m59'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and($codec->check(' B1F3M59'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and($codec->check('B-123-456'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('keeps SEDOL and ISIN distinct at the selected native type boundary', function (): void {
    expect(class_exists(Sedol::class))->toBeTrue();
    $sedol = Sedol::parse('B1F3M59');
    $isin = Isin::parse('DE0001234565');
    foreach ([['global.sedol', $isin], ['global.isin', $sedol]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('A securities identifier must retain its selected native type.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')
                ->and($error->getMessage())->not->toContain($wrong->compact())
                ->and($error->getPrevious())->toBeNull();
        }
    }
    expect(fn () => (new IdentifierCodec('global.sedol'))->parse(0))->toThrow(InputTypeException::class);
});
