<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

/**
 * Optional refinement of {@see Detectable::corroboration()} for a number type
 * whose accepting branches do not all validate the same dimensions.
 *
 * The static `corroboration()` declares a type's **maximal** corroboration
 * surface — what its deepest branch validates. Some types accept a value on
 * *less*: the Czech VAT leading-6 special form, for instance, is accepted on its
 * structure alone (its check digit is unsourced, cz.vat), so it corroborates
 * **no** checksum even though the type as a whole can. A type in that situation
 * implements this interface to report, for **this parsed value**, the dimensions
 * its accepting branch actually cleared.
 *
 * {@see \Stdnum\Detection\Detector} prefers this per-instance set when the parsed
 * value object provides it and falls back to the static `corroboration()`
 * otherwise — so the base {@see Detectable} contract is unchanged and every type
 * that does not implement this keeps its current, class-level confidence.
 */
interface BranchCorroborated
{
    /**
     * The corroboration dimensions the branch that accepted **this** value
     * actually validated — a subset of the type's static `corroboration()`.
     *
     * @return list<Corroboration>
     */
    public function corroborations(): array;
}
