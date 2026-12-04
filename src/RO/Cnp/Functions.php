<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Functions;

use DateTimeImmutable;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\Support\Clock;

// Loaded once by Composer's autoload.files; the guard makes a second include a
// no-op. The file also lies under the PSR-4 prefix, so a class_exists() probe of
// its class-like name reaches it through the autoloader, and an unguarded second
// declaration is a fatal error no caller can catch (PSR-4 §2.4: an autoloader
// "MUST NOT raise errors of any level").
if (! \function_exists(__NAMESPACE__.'\\isValidCnp')) {
    function isValidCnp(
        #[\SensitiveParameter] string $value,
        ?DateTimeImmutable $now = null,
    ): bool {
        return Cnp::isValid($value, $now);
    }

    function extractBirthDate(
        #[\SensitiveParameter] string $value,
        ?DateTimeImmutable $now = null,
    ): ?DateTimeImmutable {
        return Cnp::tryParse($value, $now)?->getBirthDate();
    }

    function extractGender(
        #[\SensitiveParameter] string $value,
        ?DateTimeImmutable $now = null,
    ): ?Gender {
        return Cnp::tryParse($value, $now)?->getGender();
    }

    function calculateAge(
        #[\SensitiveParameter] string $value,
        ?DateTimeImmutable $now = null,
    ): ?int {
        $reference = Clock::now($now);

        return Cnp::tryParse($value, $reference)?->getAgeInYears($reference);
    }

    function calculateAgeAt(
        #[\SensitiveParameter] string $value,
        DateTimeImmutable $at,
        ?DateTimeImmutable $now = null,
    ): ?int {
        return Cnp::tryParse($value, $now)?->getAgeInYears($at);
    }
}
