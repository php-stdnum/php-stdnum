<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\Qst;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Qst field and its boundaries', function (): void {
    expect(class_exists(Qst::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ca-qst.json');
    expect($rows)->toHaveCount(90);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace([' ', "\r", "\n"], '', $row['input']) : null;
        expect(Outcome::of(fn () => Qst::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Qst::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Qst::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Qst::corroboration())->toBe([]);
});

it('preserves the Qst field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Qst::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Qst::class, '1234567890TQ0001', "12 3456 7890\r\nTQ0001", '1234567890RT0001', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Qst::parse('1234567890TQ0001'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
