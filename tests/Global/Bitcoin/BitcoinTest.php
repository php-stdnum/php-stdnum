<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Bitcoin;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the authority-derived Bitcoin corpus through each entry point', function (): void {
    expect(class_exists(Bitcoin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-bitcoin.json');
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Bitcoin::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Bitcoin::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Bitcoin::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Bitcoin::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Bitcoin::class, 'fake'))->toBeFalse();
});

it('protects payment destinations and preserves each encoding’s canonical text', function (): void {
    expect(class_exists(Bitcoin::class))->toBeTrue();
    $address = 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4';
    expect(Outcome::of(fn () => Disclosure::verify(Bitcoin::class, $address, strtoupper($address), substr($address, 0, -1).'q', GenericInvalidReason::InvalidChecksum)))->toBeNull()
        ->and(array_values((array) new Bitcoin($address))[0])->toBeInstanceOf(SensitiveParameterValue::class);
    $legacy = '1FsSia9rv4NeEwvJ2GvXrX7LyxYspbN2mo';
    expect(Bitcoin::parse($legacy)->compact())->toBe($legacy);
});

it('rejects a full extra group of zero padding in a checksummed witness address', function (): void {
    // BIP-173 permits at most four unused bits. Both version-one strings have a BIP-350 checksum.
    expect(Bitcoin::check('bc1pqqqqqqqqne7r25'))->toBeNull()
        ->and(Bitcoin::check('bc1pqqqqqqqqqvauxw5'))->toBe(GenericInvalidReason::InvalidFormat);
});
