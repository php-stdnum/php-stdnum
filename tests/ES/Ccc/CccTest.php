<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\ES\Ccc;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('inserts the two Spanish controls in routing and account order at the residue boundaries', function (): void {
    // Independent Cuaderno 34-11 calculation (tests/Faker/Arithmetic/build-expectations.py).
    // The routing/account residues are 0/1, 1/0 and 10/10 respectively.
    foreach ([
        90 => ['0223', '7650', '01', '8139399909'],
        179 => ['6966', '3271', '10', '7354110155'],
        12 => ['2059', '1066', '11', '5709357657'],
    ] as $seed => [$institution, $office, $controls, $account]) {
        $expected = $institution.$office.$controls.$account;
        expect(Ccc::check($expected))->toBeNull();
        expect(Outcome::of(fn () => Ccc::fake(seed: $seed)->compact()))->toBe($expected);
    }
    expect(Ccc::corroboration())->toBe([Corroboration::Checksum]);
});

it('checks es-ccc against the authority examples and independent boundary fixtures', function (): void {
    expect(class_exists(Ccc::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/es-ccc.json');
    expect($rows)->toHaveCount(165);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Ccc::check($row['input']))->toBe($reason)
            ->and(Ccc::isValid($row['input']))->toBe($row['valid']);
    }
});

it('preserves canonical es-ccc fields and protects disclosure surfaces', function (): void {
    expect(class_exists(Ccc::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ccc::class, '00120345030000067890', '0012 0345 03 0000067890', '0012/0345/03/0000067890', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $storage = array_values((array) Ccc::parse('0012 0345 03 0000067890'));
    expect($storage)->toHaveCount(1)->and($storage[0])->toBeInstanceOf(SensitiveParameterValue::class);
});


it('preserves zeros in each of the four written fields', function (): void {
    expect(class_exists(Ccc::class))->toBeTrue();
    foreach (['0012 0345 03 0000067890', '0012.0345.03.0000067890'] as $spelling) {
        expect(Ccc::parse($spelling)->compact())->toBe('00120345030000067890');
    }
});
