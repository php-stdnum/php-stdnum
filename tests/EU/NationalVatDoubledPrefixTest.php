<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\EU\Vat;
use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;
use Stdnum\Tests\EU\TestVectors;

/*
 * The Vat and online verification doubled-prefix guard is replicated on every national VAT node's
 * prefix-free dispatch entry (`fromNationalNumber()`), but the dispatcher-level
 * corpus only exercised a handful of countries — so the guard was reachable but
 * untested in the other national validators, and `fromNationalNumber()` was
 * called in no test at all. A wrong prefix constant in any one country's copy
 * would silently re-strip and mis-accept a doubled prefix. These two tests close
 * the gap for all 27 national nodes, both directly (the national guard) and
 * through the public `EU\Vat` entry point (the routing plus the guard), with the
 * doubled forms built from committed valid specimens exactly as Vat and online verification's own
 * no-false-negative harness did.
 */

it('rejects a doubled prefix at each national fromNationalNumber() guard (Vat and online verification)', function (string $class, string $prefix, string $pn): void {
    // $pn is a committed valid national VAT in EU-prefixed form (P+N). The
    // prefix-free dispatch entry does NOT strip a prefix, so a value that still
    // leads with the country prefix is a doubled prefix and must be rejected as
    // InvalidFormat — never silently re-stripped back to a valid national number.
    assert(is_a($class, NationalVatNumber::class, true));

    $reason = null;
    try {
        $class::fromNationalNumber($pn);
    } catch (InvalidNumberException $e) {
        $reason = $e->reason;
    }

    expect($reason)->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::NATIONAL_DOUBLED_PREFIX);

it('rejects the doubled form through the public EU\Vat dispatcher (Vat and online verification)', function (string $class, string $prefix, string $pn): void {
    // Sanity anchor: the single-prefixed specimen is a genuinely valid VAT that
    // routes to this national class (guards against a mis-extracted specimen — a
    // doubled-prefix test only has teeth when the inner number really is valid).
    expect(Vat::parse($pn)->delegateType())->toBe($class);

    // The dispatcher strips exactly one prefix and routes the remainder through
    // the national guard above. Fed the fully doubled form P+P+N it must report
    // InvalidFormat, propagated (EU\Vat::national) from that national guard.
    $doubled = $prefix.$pn;

    expect(Vat::isValid($doubled))->toBeFalse()
        ->and(Vat::check($doubled))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::NATIONAL_DOUBLED_PREFIX);
