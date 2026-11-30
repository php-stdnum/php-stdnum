<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Verification;

/**
 * A number whose existence can be checked against an external authority.
 *
 * Deliberately separate from {@see \Stdnum\Contract\Validator} (interface
 * segregation): validity is a pure, offline property of the digits; existence
 * is an impure, networked property of the world. A value object declares this
 * capability and exposes the inputs a verifier needs — it performs **no** I/O
 * itself. The verifier ({@see \Stdnum\Vies\Vies}) depends on this interface, not
 * on any concrete number, so one verifier can serve every implementer.
 */
interface ExistenceVerifiable
{
    /**
     * The country code the existence service expects (e.g. VIES's "IT").
     */
    public function existenceCountryCode(): string;

    /**
     * The national number the service expects, without any country prefix.
     */
    public function existenceNationalNumber(): string;
}
