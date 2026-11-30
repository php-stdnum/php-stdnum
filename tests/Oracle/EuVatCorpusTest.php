<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EU\InvalidVatException;
use Stdnum\EU\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed EU VAT dispatcher corpus
 * (tests/Oracle/fixtures/eu-vat.json). The corpus encodes OUR verdict. With all 27
 * member-state validators landed, it agrees with python-stdnum `eu/vat` on every
 * real member state except the documented divergences below:
 *
 *   - EU (One-Stop-Shop): deliberately unsupported; the self-prefix is refused
 *     (invalid_component) where the oracle has an eu/OSS module.
 *   - Bare/empty input: both reject; we report the finer invalid_format where
 *     the oracle reports invalid_component.
 */

$corpusFile = __DIR__.'/fixtures/eu-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed EU VAT dispatcher corpus', function (array $case): void {
    expect(Vat::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Vat::parse($case['input']);
        } catch (InvalidVatException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the one remaining scope divergence (EU/OSS unsupported) now that all 27 have landed', function (): void {
    $raw = json_decode((string) file_get_contents(__DIR__.'/fixtures/eu-vat.json'), true);
    $byInput = [];
    foreach ($raw as $row) {
        $byInput[$row['input']] = $row;
    }

    // The EU/OSS self-prefix is deliberately refused while the oracle has an eu
    // module — the last standing divergence once every member state validates. (LU
    // was the final transient coverage gap; it now routes.) The reason is
    // unsupported_identifier_class, not invalid_component: the Commission publishes
    // the OSS format, so this is a real identifier we decline to model rather than
    // a malformed one (Validation and typed failures).
    foreach (['EU372000000'] as $divergent) {
        $reason = Vat::check($divergent);

        expect($byInput)->toHaveKey($divergent)
            ->and($byInput[$divergent]['valid'])->toBeFalse()
            ->and($reason instanceof BackedEnum ? $reason->value : null)->toBe('unsupported_identifier_class');
    }

    // LU70000015 has flipped from a coverage divergence to a validating dispatch.
    expect(Vat::isValid('LU70000015'))->toBeTrue()
        ->and($byInput['LU70000015']['valid'])->toBeTrue();
});
