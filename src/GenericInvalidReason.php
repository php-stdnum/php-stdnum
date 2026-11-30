<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum;

use Stdnum\Contract\InvalidReason;

/**
 * Reasons shared by numbers with no domain-specific failure modes.
 *
 * A number that can fail in ways not covered here declares its own flat enum
 * implementing {@see InvalidReason}; this enum is the
 * common baseline, not a required superset.
 */
enum GenericInvalidReason: string implements InvalidReason
{
    case InvalidFormat = 'invalid_format';
    case InvalidLength = 'invalid_length';
    case InvalidChecksum = 'invalid_checksum';
    case InvalidDate = 'invalid_date';
    case InvalidComponent = 'invalid_component';

    /**
     * The input is a **real, issued identifier of a class this type does not
     * model** — not a malformed value of this type.
     *
     * The distinction is not cosmetic. A Lithuanian ILTU foreigner code is a
     * genuine identifier held by a real person; telling its holder that it is an
     * `invalid_component` says their identifier is a typo. `isValid()` is still
     * `false` — it is not a valid *asmens kodas* — but `check()` can now say
     * *which* kind of "no" this is, so a caller can route the value instead of
     * rejecting the person.
     *
     * Declared classes live in {@see \Stdnum\Registry\UnsupportedIdentifiers},
     * and a matching predicate identifies a recognized out-of-scope class.
     */
    case UnsupportedIdentifierClass = 'unsupported_identifier_class';
}
