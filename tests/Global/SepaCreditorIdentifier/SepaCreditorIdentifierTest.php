<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\SepaCreditorIdentifier;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the SDD scheme control independently of the creditor business code', function (): void {
    expect(class_exists(SepaCreditorIdentifier::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-sepa-creditor-identifier.json');
    expect($rows)->toHaveCount(221);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(SepaCreditorIdentifier::check($row['input']))->toBe($reason)
            ->and(SepaCreditorIdentifier::isValid($row['input']))->toBe($row['valid']);
    }
    // Each of the three German business positions is restricted, including
    // the two adjacent to the check pair and the national number.
    foreach (['?0X', 'X?0', 'X0?'] as $business) {
        expect(SepaCreditorIdentifier::check('DE98'.$business.'09999999999'))->toBe(GenericInvalidReason::InvalidComponent);
    }
    expect(SepaCreditorIdentifier::corroboration())->toBe([Corroboration::Checksum]);
});

it('retains the complete creditor identifier and protects implicit disclosures', function (): void {
    expect(class_exists(SepaCreditorIdentifier::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(SepaCreditorIdentifier::class, 'DE98X0Y09999999999', 'de98 x0y 09999999999', 'DE97X0Y09999999999', GenericInvalidReason::InvalidChecksum)))->toBeNull();
});

it('varies only business designations of the Bundesbank test creditor', function (): void {
    expect(class_exists(SepaCreditorIdentifier::class))->toBeTrue();
    foreach ([0 => '266', 1 => '627', 42 => '601', -1 => '896'] as $seed => $code) {
        expect(Outcome::of(fn () => SepaCreditorIdentifier::fake(seed: $seed)->value()))->toBe('DE98'.$code.'09999999999');
    }
});
