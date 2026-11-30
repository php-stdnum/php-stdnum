<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\IN\Llpin;
use Stdnum\IN\LlpinFormat;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Llpin representations and boundaries', function (): void {
    expect(class_exists(Llpin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/in-llpin.json');
    expect($rows)->toHaveCount(90);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Llpin::check($row['input']))->toBe($reason)
            ->and(Llpin::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Llpin::corroboration())->toBe([])
        ->and(is_subclass_of(Llpin::class, Fakeable::class))->toBeTrue();
});

it('preserves canonical Llpin text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Llpin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Llpin::class, 'ZZX0004', 'zzx-0004', 'ZZ1-0004', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(Llpin::parse('ZZX0004')->format(LlpinFormat::Separated))->toBe('ZZX-0004');
    $properties = array_values((array) Llpin::parse('ZZX0004'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
