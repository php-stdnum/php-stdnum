<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\NG\Nin;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Nin::class))->toBeTrue();
});

it('applies the source-qualified Nin grammar and typed rejections', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ng-nin.json');
    expect($rows)->toHaveCount(17);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Nin::check($row['input']))->toBe($reason)
            ->and(Nin::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nin::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Nin::check(str_repeat('0', 128)))->toBe(Reason::InvalidLength)
        ->and(Nin::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Nin::corroboration())->toBe([])
        ->and(method_exists(Nin::class, 'fake'))->toBeTrue();
});

it('masks Nin and permits explicit canonical disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Nin::class, '00000000001', '00000000001', '0000000000X', Reason::InvalidFormat)))->toBeNull();
    $object = Nin::parse('00000000001');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
