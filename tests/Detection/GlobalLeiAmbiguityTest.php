<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\Global\Iban;
use Stdnum\Global\Lei;
use Stdnum\Kind;
use Stdnum\Scheme;

// Independently constructed with integer arithmetic over SWIFT103's AT 5!n11!n
// form and the two different MOD97 input orders. These are local structural
// specimens, without assignment, non-assignment or holder guarantees.
it('exposes both LEI and IBAN readings without choosing an issuer or holder', function (string $value): void {
    expect(class_exists(Lei::class))->toBeTrue();
    expect(Iban::check($value))->toBeNull()->and(Lei::check($value))->toBeNull();
    $detector = new Detector();
    foreach ([Scope::everything(), Scope::global()] as $scope) {
        $list = $detector->detect($value, $scope);
        expect(array_column($list->all(), 'id'))->toBe([Iban::class, Lei::class])
            ->and($list->isAmbiguous())->toBeTrue()->and($list->best())->toBeNull();
        $old = $list->all()[0];
        expect($old->id)->toBe(Iban::class)->and($old->name)->toBe('International Bank Account Number')
            ->and($old->iso)->toBeNull()->and($old->scheme())->toBe(Scheme::Global)
            ->and($old->kind)->toBe(Kind::Bank)->and($old->kinds)->toBe([Kind::Bank])
            ->and($old->matchedFacet)->toBeNull()->and($old->corroborations)->toBe([Corroboration::Checksum])
            ->and($old->parsed)->toBeInstanceOf(Iban::class);
        foreach ($list as $candidate) {
            expect($candidate->parsed?->compact())->toBe($value)->and($candidate->confidence())->toBe(1);
        }
    }
    expect(array_column($detector->detect($value, Scope::kind(Kind::Bank))->all(), 'id'))->toBe([Iban::class])
        ->and(array_column($detector->detect($value, Scope::kind(Kind::Company))->all(), 'id'))->toBe([Lei::class]);
})->with([
    'first joint residue' => ['AT100000000000000144'],
    'joint residue 2' => ['AT100000000000000241'],
    'joint residue 3' => ['AT100000000000000338'],
    'joint residue 4' => ['AT100000000000000435'],
    'joint residue 5' => ['AT100000000000000532'],
    'joint residue 6' => ['AT100000000000000629'],
    'joint residue 7' => ['AT100000000000000726'],
    'joint residue 8' => ['AT100000000000000823'],
    'last bounded joint residue' => ['AT100000000000000920'],
]);
