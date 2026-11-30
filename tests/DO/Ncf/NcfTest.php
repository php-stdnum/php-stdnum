<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DO\Ncf;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the issuer-derived NCF vectors', function (): void {
    expect(class_exists(Ncf::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/do-ncf.json');
    expect($rows)->toHaveCount(379);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Ncf::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Ncf::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Ncf::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Ncf::corroboration())->toBe([])
        ->and(method_exists(Ncf::class, 'fake'))->toBeTrue();
});

it('preserves NCF explicitly and protects its implicit disclosure', function (): void {
    expect(class_exists(Ncf::class))->toBeTrue();
    foreach ([
        'A020010210100000005' => 'A020010210100000005',
        'P010010010200032705' => 'P010010010200032705',
        'b0100000522' => 'B0100000522',
        '00000000B0100000001' => 'B0100000001',
        'b179999999900000000' => 'B1799999999',
        'E310000000001' => 'E310000000001',
    ] as $spelling => $canonical) {
        expect(Outcome::of(fn () => Ncf::parse((string) $spelling)->compact()))->toBe($canonical);
    }
    expect(Outcome::of(fn () => Disclosure::verify(Ncf::class, 'B0100000001', '00000000b0100000001', 'B01-00000001', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Ncf::parse('00000000b0100000001'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
