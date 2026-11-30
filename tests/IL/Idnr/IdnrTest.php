<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\IL\Idnr;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Idnr::class))->toBeTrue();
});

it('applies the source-qualified Idnr grammar and typed rejections', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/il-idnr.json');
    expect($rows)->toHaveCount(27);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Idnr::check($row['input']))->toBe($reason)
            ->and(Idnr::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Idnr::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Idnr::check(str_repeat('0', 128)))->toBe(Reason::InvalidLength)
        ->and(Idnr::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Idnr::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Idnr::class, 'fake'))->toBeTrue();
});

it('masks Idnr and permits explicit canonical disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Idnr::class, '000000018', '000000018', '000000019', Reason::InvalidChecksum)))->toBeNull();
    $object = Idnr::parse('000000018');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
