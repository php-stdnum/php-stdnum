<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\JP\IndividualNumber;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(IndividualNumber::class))->toBeTrue();
});

it('applies the source-qualified IndividualNumber grammar and typed rejections', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/jp-individual-number.json');
    expect($rows)->toHaveCount(30);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(IndividualNumber::check($row['input']))->toBe($reason)
            ->and(IndividualNumber::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => IndividualNumber::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? str_replace(' ', '', $row['input']) : null);
    }
    expect(IndividualNumber::check(str_repeat('0', 128)))->toBe(Reason::InvalidLength)
        ->and(IndividualNumber::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(IndividualNumber::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(IndividualNumber::class, 'fake'))->toBeFalse();
});

it('masks IndividualNumber and permits explicit canonical disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(IndividualNumber::class, '123456789018', '1234 5678 9018', '12345678901X', Reason::InvalidFormat)))->toBeNull();
    $object = IndividualNumber::parse('1234 5678 9018');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('distinguishes every statutory control position and residue branch', function (): void {
    // Article 5 numbers positions from the right. With a single 1, its weight is the entire sum.
    foreach (str_split('56789456789') as $position => $control) {
        $body = str_repeat('0', $position).'1'.str_repeat('0', 10 - $position);
        foreach (range(0, 9) as $digit) {
            expect(IndividualNumber::check($body.$digit))->toBe((string) $digit === $control ? null : Reason::InvalidChecksum);
        }
    }
    // Rightmost body digit 6 gives remainder 1, while a zero body gives remainder 0.
    foreach (['00000000006', '00000000000'] as $body) {
        foreach (range(0, 9) as $digit) {
            expect(IndividualNumber::check($body.$digit))->toBe($digit === 0 ? null : Reason::InvalidChecksum);
        }
    }
});
