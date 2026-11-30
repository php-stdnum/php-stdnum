<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\LK\Nic;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Nic::class))->toBeTrue();
});

it('applies the source-qualified Nic grammar and typed rejections', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/lk-nic.json');
    expect($rows)->toHaveCount(29);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Nic::check($row['input']))->toBe($reason)
            ->and(Nic::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nic::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? strtoupper($row['input']) : null);
    }
    expect(Nic::check(str_repeat('0', 128)))->toBe(Reason::InvalidLength)
        ->and(Nic::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Nic::corroboration())->toBe([])
        ->and(method_exists(Nic::class, 'fake'))->toBeTrue();
});

it('masks Nic and permits explicit canonical disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Nic::class, '000010001V', '000010001v', '000010001Z', Reason::InvalidFormat)))->toBeNull();
    $object = Nic::parse('000010001v');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
