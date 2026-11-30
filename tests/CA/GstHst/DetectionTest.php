<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\BusinessNumber;
use Stdnum\CA\GstHst;
use Stdnum\Detection\Scope;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Tests\CA\GstHst\TestVectors;

it('registers the complete GST HST structural identity under CA VAT and Tax', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    expect(array_column(Registry::all(), 'class'))->toContain(GstHst::class);
    expect(Registry::resolve('ca.gst_hst')['class'])->toBe(GstHst::class);
    foreach ([Scope::country(Iso::CA), Scope::kind(Kind::Vat), Scope::kind(Kind::Tax), Scope::everything()] as $scope) {
        $all = Stdnum::detect('012345678 RT 0001', $scope)->all();
        $matches = array_values(array_filter($all, static fn ($candidate): bool => $candidate->id === GstHst::class));
        expect($matches)->toHaveCount(1);
        $candidate = $matches[0];
        expect($candidate->iso)->toBe(Iso::CA)->and($candidate->kind)->toBe(Kind::Vat)
            ->and($candidate->kinds)->toBe([Kind::Vat, Kind::Tax])->and($candidate->matchedFacet)->toBe($scope->matchedFacet())
            ->and($candidate->corroborations)->toBe([])->and($candidate->confidence())->toBe(0)
            ->and($candidate->broadScan)->toBe($scope->isEverything())
            ->and($candidate->parsed)->toBeInstanceOf(GstHst::class)
            ->and($candidate->parsed->compact())->toBe('012345678RT0001');
        expect(array_column($all, 'id'))->not->toContain(BusinessNumber::class);
    }
});

it('never treats GST HST program context as Company Person or EU membership', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    foreach ([Scope::kind(Kind::Person), Scope::kind(Kind::Company), Scope::region(Region::EU)] as $scope) {
        expect(array_column(Stdnum::detect('012345678RT0001', $scope)->all(), 'id'))->not->toContain(GstHst::class);
    }
});

it('detects independently frozen complete GST HST examples without inferring registration', function (string $input, string $canonical): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    $list = Stdnum::detect($input, Scope::country(Iso::CA));
    expect(array_column($list->all(), 'id'))->toBe([GstHst::class])
        ->and($list->all()[0]->parsed->compact())->toBe($canonical)
        ->and($list->all()[0]->corroborations)->toBe([])->and($list->all()[0]->confidence())->toBe(0);
})->with(array_map(static fn (array $row): array => [$row[0], $row[1]], TestVectors::VALID));

it('does not detect malformed partial or foreign-program inputs as GST HST', function (string $input): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    expect(array_column(Stdnum::detect($input, Scope::country(Iso::CA))->all(), 'id'))->not->toContain(GstHst::class);
})->with(array_map(static fn (array $row): array => [$row[0]], TestVectors::INVALID));
