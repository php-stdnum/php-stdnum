<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CO\Nit;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks DIAN RUT identifiers and every supported position of an explicit verification digit', function (): void {
    expect(class_exists(Nit::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/co-nit.json');
    expect($rows)->toHaveCount(80);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Nit::check($row['input']))->toBe($reason)
            ->and(Nit::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Nit::corroboration())->toBe([])
        ->and(method_exists(Nit::class, 'fake'))->toBeTrue();
});

it('preserves RUT box five and keeps the separate DV unambiguous', function (): void {
    expect(class_exists(Nit::class))->toBeTrue();
    foreach ([['00.001', '00001'], ['1', '1'], ['8603242181', '8603242181'],
        ['860.324.218-1', '860324218'], ['1.000.000.000-1', '1000000000'],
        ['1.000.000.000.000', '1000000000000']] as [$input, $body]) {
        expect(Outcome::of(fn () => Nit::parse($input)->compact()))->toBe($body);
    }
});

it('masks the NIT body and redacts malformed or mistyped verification digits', function (): void {
    expect(class_exists(Nit::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nit::class, '860324218', '860.324.218-1', '860.324.218-2', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    expect(array_values((array) Nit::parse('1')))->toHaveCount(1)
        ->and(array_values((array) Nit::parse('1'))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
