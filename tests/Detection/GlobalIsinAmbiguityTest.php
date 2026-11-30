<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CH\Uid;
use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\Global\Isin;
use Stdnum\Global\Isrc;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Scheme;

// Existing constructed UID vectors, independently expanded for ISIN control.
// CHE000000000: ISIN decimal121714000000000, Luhn sum20; UID weighted sum0.
// CHE099999997: ISIN decimal121714099999997, Luhn sum90; UID weighted sum279.
// These are structural collisions, without assignment or instrument claims.
it('preserves both UID and ISIN readings while explicit scopes select their own type', function (string $value): void {
    expect(Uid::check($value))->toBeNull()->and(Isin::check($value))->toBeNull();
    $detector = new Detector();
    $all = $detector->detect($value, Scope::everything());
    expect(array_column($all->all(), 'id'))->toBe([Uid::class, Isin::class, Isrc::class])
        ->and(array_column($all->top(), 'id'))->toBe([Uid::class, Isin::class])
        ->and($all->isAmbiguous())->toBeTrue()->and($all->best())->toBeNull();
    [$uid, $isin] = $all->all();
    expect($uid->name)->toBe('Swiss enterprise UID')->and($uid->iso)->toBe(Iso::CH)
        ->and($uid->scheme())->toBeNull()->and($uid->kind)->toBe(Kind::Company)
        ->and($uid->kinds)->toBe([Kind::Company])->and($uid->matchedFacet)->toBeNull()
        ->and($uid->parsed)->toBeInstanceOf(Uid::class);
    expect($isin->name)->toBe('International Securities Identification Number')->and($isin->iso)->toBeNull()
        ->and($isin->scheme())->toBe(Scheme::Global)->and($isin->kind)->toBe(Kind::Security)
        ->and($isin->kinds)->toBe([Kind::Security])->and($isin->matchedFacet)->toBeNull()
        ->and($isin->parsed)->toBeInstanceOf(Isin::class);
    foreach ([$uid, $isin] as $candidate) {
        expect($candidate->parsed?->compact())->toBe($value)->and($candidate->confidence())->toBe(1)
            ->and($candidate->corroborations)->toBe([Corroboration::Checksum])->and($candidate->broadScan)->toBeTrue();
    }
    foreach ([Scope::country(Iso::CH), Scope::kind(Kind::Company)] as $scope) {
        $selected = $detector->detect($value, $scope);
        expect(array_column($selected->all(), 'id'))->toBe([Uid::class])
            ->and($selected->isAmbiguous())->toBeFalse()->and($selected->best()?->id)->toBe(Uid::class);
    }
    foreach ([Scope::global(), Scope::kind(Kind::Security)] as $scope) {
        $selected = $detector->detect($value, $scope);
        expect(array_column($selected->all(), 'id'))->toBe($scope->describe() === 'scheme=global' ? [Isin::class, Isrc::class] : [Isin::class])
            ->and($selected->isAmbiguous())->toBeFalse()->and($selected->best()?->id)->toBe(Isin::class);
    }
    expect(array_column($detector->detect($value, Scope::kind(Kind::Recording))->all(), 'id'))->toBe([Isrc::class]);
    expect($detector->detect($value, Scope::kind(Kind::Bank))->isEmpty())->toBeTrue();
})->with([
    'constructed all-zero UID body' => ['CHE000000000'],
    'constructed leading-zero UID body' => ['CHE099999997'],
]);
