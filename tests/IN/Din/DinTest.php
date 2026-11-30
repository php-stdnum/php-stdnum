<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\IN\Din;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Din representations and boundaries', function (): void {
    expect(class_exists(Din::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/in-din.json');
    expect($rows)->toHaveCount(38);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Din::check($row['input']))->toBe($reason)
            ->and(Din::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Din::corroboration())->toBe([])
        ->and(method_exists(Din::class, 'fake'))->toBeTrue();
});

it('preserves canonical Din text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Din::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Din::class, '00000000', '00000000', '00A00000', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Din::parse('00000000'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
