<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

use DateTimeImmutable;

/**
 * A {@see NationalVatNumber} whose national validation depends on the current
 * time — the Bulgarian, Czech and Latvian VAT forms that embed a personal code
 * and validate its birth date. Its prefix-free dispatch entry therefore accepts
 * an injectable reference instant.
 *
 * The {@see \Stdnum\EU\Vat} dispatcher resolves the country prefix and hands the
 * bare national number to {@see fromNationalNumber()}. Without this seam the
 * dispatcher called the plain `NationalVatNumber::fromNationalNumber(string)`,
 * and the delegate dropped the `$now` its own constructor accepts — so an EU VAT
 * routed to one of these forms could not be pinned to a reference instant and
 * read the wall clock instead. A delegate that also validates a date declares
 * this so the dispatcher can forward the instant; the date-free delegates (the
 * majority) stay plain {@see NationalVatNumber}.
 *
 * A type implements this ALONGSIDE {@see TemporalDetectable} (not through it):
 * merging the two into one interface collides `NationalVatNumber`'s inherited
 * narrow `tryParse` with the widened one, whereas a class reconciles both with a
 * single concrete `tryParse`.
 */
interface TemporalNationalVatNumber extends NationalVatNumber
{
    /**
     * Validate an already-bare national VAT number at an explicit reference
     * instant (the dispatcher has removed the country prefix). As with the plain
     * form it does not strip a prefix, so a doubled prefix is rejected; the
     * instant defaults to the current time when null.
     */
    public static function fromNationalNumber(string $number, ?DateTimeImmutable $now = null): self;
}
