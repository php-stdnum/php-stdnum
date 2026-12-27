<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

/**
 * A national VAT validator reachable through the {@see \Stdnum\EU\Vat} dispatcher.
 *
 * The dispatcher maps the Greek EL prefix to GR and passes the bare national
 * portion to fromNationalNumber(). A second prefix is malformed input.
 *
 * The public constructor keeps stripping a leading prefix for standalone use
 * (`DE\Vat::parse('DE135792460')`); only the dispatcher path is prefix-free.
 *
 * {@see \Stdnum\EU\Vat::fromNational()} accepts only registered national types. It
 * throws an `InvalidArgumentException` for any other implementation.
 */
interface NationalVatNumber extends Detectable
{
    /**
     * Validate an already-bare national VAT number (the dispatcher has removed
     * the country prefix). Does not strip a prefix: a value still leading with
     * this country's VAT prefix is a doubled prefix and is rejected as an invalid
     * format. Returns the validated national value object.
     */
    public static function fromNationalNumber(string $number): self;
}
