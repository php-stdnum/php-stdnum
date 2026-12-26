<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

/**
 * The "97-complement" control value `97 − (body mod 97)` over a decimal `body`,
 * in range `1..97` (a remainder `0..96` maps to `97..1`; never `0`).
 *
 * This is the mod-97 check number the Belgian national numbers (the RRN and BIS
 * via {@see \Stdnum\Support\BelgianNationalNumber}, and the enterprise VAT number
 * {@see \Stdnum\BE\Vat}) and the French NIR ({@see \Stdnum\FR\Nir}) are built on:
 * the two-digit control that, appended to the body, the issuing authority
 * publishes. It is **not** ISO/IEC 7064 MOD 97,10
 * ({@see \Stdnum\Algorithm\Iso7064Mod97_10}), which reads the whole value
 * *including* its check digits and tests `≡ 1 (mod 97)` over a base-36 expansion —
 * a different mechanism.
 *
 * It lives in `Support` beside {@see modDecimalString()} — which it **reuses**, so
 * the 32-bit-safe digit fold is shared, not re-implemented — rather than in
 * `Stdnum\Algorithm`, which is deliberately self-contained (it depends on nothing
 * in `Support`). Portability and shared primitives.
 *
 * Mechanism only (docs/development/architecture.md#portability-and-shared-primitives): each caller keeps its own **policy** — how it builds
 * `body` (the French Corsica `2A`/`2B` letter substitution; the Belgian century's
 * `2`-prefix), and how it compares or maps the result (the Belgian VAT number
 * compares it *literally* to reject the impossible `00`/`98`/`99` spellings a
 * whole-number congruence check would admit — be.vat).
 *
 * @internal
 */
final class Mod97Complement
{
    /**
     * `97 − (body mod 97)`, range `1..97`.
     *
     * Precondition (inherited from {@see modDecimalString()}): `$body` is ASCII
     * decimal digits; callers validate the character set first.
     */
    public static function of(#[\SensitiveParameter] string $body): int
    {
        return 97 - modDecimalString($body, 97);
    }
}
