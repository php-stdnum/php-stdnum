<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Reality\RealityCorpus;

/*
 * No committed corpus may carry a value that can belong to a natural person. The
 * Lithuanian VAT number is nine digits for legal entities and twelve for
 * temporarily registered payers and natural persons (VAT number (PVM mokėtojo kodas)), so the corpus loader
 * refuses the twelve-digit form on the way in, whatever route the value took.
 */

it('refuses to load a corpus carrying the twelve-digit Lithuanian VAT form', function (): void {
    // The repository's own synthetic twelve-digit vector (tests/LT/Vat/TestVectors),
    // which LT\Vat accepts: the guard is about personal data, not format.
    expect(Stdnum\LT\Vat::isValid('310000000017'))->toBeTrue();

    expect(fn (): RealityCorpus => new RealityCorpus(
        'Stdnum\\LT\\Vat',
        'LT',
        RealityCorpus::EXPECT_ISSUED,
        [],
        ['310000000017'],
        'fabricated.json',
    ))->toThrow(RuntimeException::class, 'twelve-digit Lithuanian VAT form');
});
