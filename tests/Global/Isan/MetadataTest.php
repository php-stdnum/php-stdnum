<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\Global\Isan;
use Stdnum\Global\Visan;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Scheme;

it('discovers two distinct audiovisual types without changing the identity of earlier kinds', function (): void {
    expect(interface_exists(Stdnum\Verification\ExistenceVerifiable::class))->toBeTrue();
    expect(array_column(Kind::cases(), 'value'))->toBe([
        'person', 'company', 'tax', 'vat', 'bank', 'security', 'product', 'recording', 'musical_work', 'public_identity', 'audiovisual_work', 'object', 'customs', 'document', 'postal_routing', 'economic_activity',
    ])
        ->and(array_column(Registry::byKind(Kind::AudiovisualWork), 'id'))->toBe(['global.isan', 'global.visan']);
    foreach (['global.isan' => Isan::class, 'global.visan' => Visan::class] as $id => $class) {
        $entry = Registry::resolve($id);
        expect($entry['class'])->toBe($class)->and($entry['iso'])->toBeNull()->and($entry['scheme'])->toBe('global')
            ->and(Registry::kindsOf($entry))->toBe(['audiovisual_work'])->and(Registry::idFor($class))->toBe($id)
            ->and(is_subclass_of($class, Fakeable::class))->toBeTrue()
            ->and(is_subclass_of($class, SemanticExtractor::class))->toBeTrue()
            ->and(is_subclass_of($class, Stdnum\Verification\ExistenceVerifiable::class))->toBeFalse()
            ->and($class::corroboration())->toBe([Corroboration::Checksum]);
        foreach (Iso::cases() as $iso) {
            expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain($id);
        }
        foreach (Kind::cases() as $kind) {
            expect(in_array($id, array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::AudiovisualWork);
        }
    }
});

it('keeps full version text and embedded work extraction separate in detection without a confidence bonus', function (): void {
    $detector = new Detector();
    $work = '000000003A8D0000Z';
    $version = '000000003A8D0000Z000000006';
    expect(Visan::parse($version)->getIsan()->compact())->toBe($work)
        ->and(Isan::isValid($version))->toBeFalse()->and(Visan::isValid($work))->toBeFalse();
    foreach ([Scope::global(), Scope::kind(Kind::AudiovisualWork), Scope::everything()] as $scope) {
        foreach ([$work => Isan::class, $version => Visan::class] as $raw => $class) {
            $list = $detector->detect($raw, $scope);
            $matches = array_values(array_filter($list->all(), static fn ($candidate): bool => in_array($candidate->id, [Isan::class, Visan::class], true)));
            expect($matches)->toHaveCount(1)->and($matches[0]->id)->toBe($class)
                ->and($matches[0]->confidence())->toBe(1)->and($matches[0]->corroborations)->toBe([Corroboration::Checksum])
                ->and($matches[0]->kinds)->toBe([Kind::AudiovisualWork])->and($matches[0]->scheme())->toBe(Scheme::Global);
        }
    }
});
