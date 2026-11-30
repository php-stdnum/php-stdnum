<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Verification;

/**
 * The ternary outcome of an existence check.
 *
 * The third arm — {@see Undetermined} — is the whole point: a verification that
 * could not complete (timeout, rate limit, member-state down, transport error,
 * garbled response) is **not** evidence that the number does not exist. It is a
 * first-class outcome, never collapsed into {@see NotExists}.
 *
 * **Semantics caveat.** For a VAT number, "exists" means exactly what VIES
 * answers: *valid for cross-border transactions within the EU*. A trader
 * registered **only domestically** (common in DE/ES) is a real business that VIES
 * reports negative — the EC's own label is *"invalid VAT number for cross border
 * transactions within the EU"* (docs/development/architecture.md#vat-and-online-verification), not "does not exist". Read
 * {@see NotExists} as "not VIES-valid for intra-EU trade", never as "no such
 * entity".
 */
enum ExistenceStatus
{
    /** Confirmed registered and valid for the check performed (VIES: valid for cross-border EU trade). */
    case Exists;

    /**
     * The check completed with a **negative verdict**. For VIES this is the EC's
     * *"invalid … for cross border transactions within the EU"* — a
     * domestically-registered-only trader is a real entity that lands here. This is
     * **not** "no such entity"; see the enum docblock.
     */
    case NotExists;

    /** The check could not complete (timeout, rate limit, MS down, transport/schema error) — no verdict reached; never collapsed into {@see NotExists}. */
    case Undetermined;
}
