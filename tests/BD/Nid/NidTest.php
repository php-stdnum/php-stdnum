<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BD\Nid;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Nid::class))->toBeTrue();
});

it('applies the source-qualified Nid grammar and typed rejections', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/bd-nid.json');
    expect($rows)->toHaveCount(23);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Nid::check($row['input']))->toBe($reason)
            ->and(Nid::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nid::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Nid::check(str_repeat('0', 128)))->toBe(Reason::InvalidLength)
        ->and(Nid::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Nid::corroboration())->toBe([])
        ->and(method_exists(Nid::class, 'fake'))->toBeTrue();
});

it('masks Nid and permits explicit canonical disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Nid::class, '0123405678901', '0123405678901', '012340567890X', Reason::InvalidFormat)))->toBeNull();
    $object = Nid::parse('0123405678901');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
