<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CN\Ric;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Ric::class))->toBeTrue();
});

it('checks the independently adjudicated Chinese citizen number fixture corpus', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/cn-ric.json');
    expect($rows)->toHaveCount(579);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Outcome::of(fn () => Ric::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Ric::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Ric::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Ric::check(str_repeat('0', 128)))->toBe(Reason::InvalidLength)
        ->and(Ric::check(str_repeat('7', 129)))->toBe(InputRejection::TooLarge)
        ->and(Ric::corroboration())->toBe([])
        ->and(method_exists(Ric::class, 'fake'))->toBeTrue();
});

it('protects the Chinese citizen number across native disclosure surfaces', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Ric::class, '000000200002290002', '000000200002290002', '000000200002290003', Reason::InvalidChecksum)))->toBeNull();
    $object = Ric::parse('000000200002290002');
    expect(array_values((array) $object))->toHaveCount(2)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('compares the full birth date with the supplied civil day at every entry point', function (): void {
    $value = '000000200002290002';
    $before = new DateTimeImmutable('2000-02-28T23:59:59-03:00');
    $birth = new DateTimeImmutable('2000-02-29T00:00:00+12:00');
    expect(Ric::check($value, now: $before))->toBe(Reason::InvalidDate)
        ->and(Ric::tryParse($value, now: $before))->toBeNull()
        ->and(Ric::isValid($value, now: $before))->toBeFalse()
        ->and(fn () => Ric::parse($value, now: $before))->toThrow(Stdnum\CN\InvalidRicException::class)
        ->and(Outcome::of(fn () => Ric::parse($value, now: $birth)->value()))->toBe($value)
        ->and(Ric::isValid($value, now: $birth))->toBeTrue()
        ->and(Ric::parse('000000991231001', now: new DateTimeImmutable('1890-01-01'))->value())->toBe('000000991231001');
});

it('checks the Annex A.2 address positions independently and retains the full historical year suffix', function (): void {
    // Synthetic 2000 leap day and sequence 042. Annex B assigns a weighted
    // polynomial residue of one to the complete eighteen-character field.
    expect(Ric::check('440524200002290424'))->toBeNull()
        ->and(Ric::check('440524200002290423'))->toBe(Reason::InvalidChecksum)
        ->and(Ric::check('440524020229042'))->toBe(Reason::InvalidDate)
        ->and(Ric::check('440524040229042'))->toBeNull();
});
