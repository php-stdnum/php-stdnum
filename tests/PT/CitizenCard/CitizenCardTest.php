<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\PT\CitizenCard;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified CitizenCard representations and boundaries', function (): void {
    expect(class_exists(CitizenCard::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/pt-citizen-card.json');
    expect($rows)->toHaveCount(216);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(CitizenCard::check($row['input']))->toBe($reason)
            ->and(CitizenCard::isValid($row['input']))->toBe($row['valid']);
    }
    expect(CitizenCard::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(CitizenCard::class, 'fake'))->toBeTrue();
});

it('preserves canonical CitizenCard text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(CitizenCard::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(CitizenCard::class, '000000000ZZ4', '00000000 0 zz4', '00000000 0 ZZ5', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) CitizenCard::parse('00000000 0 zz4'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
