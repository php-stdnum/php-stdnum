<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\IN\Epic;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Epic representations and boundaries', function (): void {
    expect(class_exists(Epic::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/in-epic.json');
    expect($rows)->toHaveCount(40);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Epic::check($row['input']))->toBe($reason)
            ->and(Epic::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Epic::corroboration())->toBe([])
        ->and(method_exists(Epic::class, 'fake'))->toBeTrue();
});

it('preserves canonical Epic text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Epic::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Epic::class, 'QZX0000007', 'qzx0000007', 'QZX00000X7', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Epic::parse('qzx0000007'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
