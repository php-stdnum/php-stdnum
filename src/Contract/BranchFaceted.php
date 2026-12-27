<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

use Stdnum\Kind;

/**
 * Optional refinement of a type's `#[NumberType]` kind facets for a number family
 * whose branches do not all serve the same purpose.
 *
 * The attribute declares a type's **maximal** facet set — every purpose the family
 * serves for *some* holder. That is the right granularity for deciding which types
 * a scope should even try, and the wrong granularity for answering about a value:
 * Portugal's NIF is one family covering natural persons and companies, so a
 * class-wide `Person` facet reports an entity-category `5xx` NIF as a person, while
 * removing it would lose every natural-person NIF the type does model. Neither edit
 * is right, because the fact being asserted is about the **value**, not the class.
 *
 * A type in that situation implements this interface to report, for **this parsed
 * value**, the facets its accepting branch actually serves. This is deliberately
 * the same shape as {@see BranchCorroborated}: static declaration = what the type
 * can do, instance method = what this value did.
 *
 * {@see \Stdnum\Detection\Detector} uses it twice — to label the candidate, and to
 * drop it when the scope asked for a facet this particular value does not serve. A
 * type that does not implement it keeps its class-level facets for every value, so
 * the base contract is unchanged.
 */
interface BranchFaceted
{
    /**
     * The kind facets **this** value serves — a subset of the type's declared
     * `#[NumberType]` kinds. {@see \Stdnum\EU\Vat} is the exception. It declares only
     * `vat` and returns the kinds of the national number.
     *
     * Must never be empty: a value that validated serves at least the purpose its
     * type exists for.
     *
     * @return list<Kind>
     */
    public function kinds(): array;
}
