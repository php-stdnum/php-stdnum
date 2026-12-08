<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

/**
 * What an issuing authority says about a candidate identifier.
 *
 * A gate that collapses "the
 * authority could not be reached" into "the authority agreed" is exactly the
 * kind of self-ratifying evidence behind the Lithuanian VAT false negative: it
 * lets an unverifiable rejecting rule report a pass. {@see Indeterminate} is
 * therefore never evidence, and the runner counts it separately from both
 * agreement and disagreement.
 */
enum RealityVerdict: string
{
    /** The authority confirms this identifier is issued / structurally valid. */
    case Valid = 'valid';

    /** The authority states this identifier is structurally invalid. */
    case StructurallyInvalid = 'structurally_invalid';

    /**
     * Well-formed but not assigned to anyone. Says nothing about structural
     * validity — a validator is right to accept it (BE KBO's
     * `NIET TOEGEWEZEN`, VIES's `INVALID` for an unregistered-but-well-formed
     * number).
     */
    case Unassigned = 'unassigned';

    /** Transport failed or the authority reported that its service was unavailable. */
    case Indeterminate = 'indeterminate';

    /** A received response did not match the authority's supported answer format. */
    case InvalidResponse = 'invalid_response';
}
