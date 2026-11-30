<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AE\EmiratesId;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified AE EmiratesId representations and boundaries', function (): void {
    expect(class_exists(EmiratesId::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ae-emirates-id.json');
    expect($rows)->toHaveCount(53);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(EmiratesId::check($row['input']))->toBe($reason)
            ->and(EmiratesId::isValid($row['input']))->toBe($row['valid']);
    }
    expect(EmiratesId::corroboration())->toBe([])
        ->and(method_exists(EmiratesId::class, 'fake'))->toBeTrue();
});

it('preserves canonical AE EmiratesId text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(EmiratesId::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(EmiratesId::class, '784000000000000', '784-0000-0000000-0', '78400000000000X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) EmiratesId::parse('784-0000-0000000-0'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
