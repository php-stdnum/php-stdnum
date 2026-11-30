<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DE\WIdNr;
use Stdnum\DE\WIdNrFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified WIdNr representations and boundaries', function (): void {
    expect(class_exists(WIdNr::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/de-widnr.json');
    expect($rows)->not->toBeEmpty();
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(WIdNr::check($row['input']))->toBe($reason)
            ->and(WIdNr::isValid($row['input']))->toBe($row['valid']);
    }
    expect(WIdNr::corroboration())->toBe([])
        ->and(method_exists(WIdNr::class, 'fake'))->toBeTrue();
});

it('preserves canonical WIdNr text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(WIdNr::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(WIdNr::class, 'DE12345678900001', 'DE123456789-00001', 'D!123456789-00001', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(WIdNr::parse('DE12345678900001')->format(WIdNrFormat::Separated))->toBe('DE123456789-00001');
    expect(WIdNr::parse('DE123456789')->format(WIdNrFormat::Separated))->toBe('DE123456789');
    $properties = array_values((array) WIdNr::parse('DE12345678900001'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
