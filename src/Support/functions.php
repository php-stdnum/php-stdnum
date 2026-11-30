<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

// Loaded once by Composer's autoload.files; the guard makes a second include a
// no-op. The file also lies under the PSR-4 prefix, so a class_exists() probe of
// its class-like name reaches it through the autoloader, and an unguarded second
// declaration is a fatal error no caller can catch (PSR-4 §2.4: an autoloader
// "MUST NOT raise errors of any level").
if (! \function_exists(__NAMESPACE__.'\\modDecimalString')) {
    /**
     * @internal
     *
     * Reduce an arbitrarily long **decimal** string modulo `$mod`, folding the
     * modulus in digit by digit (`r = (r·10 + dᵢ) mod n`).
     *
     * This is the architecture-independent alternative to `(int) $digits % $mod`,
     * which is only correct while `$digits` fits in a native integer. A 10- or
     * 11-digit VAT number exceeds `PHP_INT_MAX` on a 32-bit build, where the cast
     * clamps to `PHP_INT_MAX` and yields a modulo unrelated to the number — a latent
     * false positive/negative. Because every intermediate here stays below `n·10`,
     * the result is identical on 32-bit and 64-bit and for strings of any length
     * (the same fold {@see \Stdnum\Algorithm\Iso7064Mod97_10} uses).
     *
     * Precondition: `$digits` contains only ASCII decimal digits (`0-9`) and `$mod`
     * is positive; callers validate the character set before calling. An empty
     * string reduces to `0`.
     *
     * The fold itself is {@see DecimalString::mod()}, a class that mutation testing
     * can reach (this function is declared before Pest starts serving mutants).
     */
    function modDecimalString(#[\SensitiveParameter] string $digits, int $mod): int
    {
        return DecimalString::mod($digits, $mod);
    }
}
