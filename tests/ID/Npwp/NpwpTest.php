<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\ID\Npwp;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Npwp::class))->toBeTrue();
});

it('checks source-qualified Npwp examples, boundaries and malformed representations', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/id-npwp.json');
    expect($rows)->toHaveCount(14);
    foreach ($rows as $row) {
        expect(Npwp::isValid($row['input']))->toBe($row['valid'])
            ->and(Npwp::check($row['input']) === null)->toBe($row['valid']);
    }
    expect(Npwp::check('12345678907200'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Npwp::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Npwp::corroboration())->toBe([])
        ->and(method_exists(Npwp::class, 'fake'))->toBeTrue();
});

it('keeps Npwp values private across parsing, rendering, errors and storage', function (): void {
    Disclosure::verify(Npwp::class, '123456789072000', '12.345.678.9-072.000', '12345678907200A', GenericInvalidReason::InvalidFormat);
    $object = Npwp::parse('123456789072000');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
