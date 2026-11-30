<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LU;

/**
 * Presentation formats for {@see LegalMatricule::format()}.
 *
 * `Raw` is the canonical 11 digits; `Masked` hides the sequence, keeping the year,
 * legal-form code and check digit as `AAAAFF****C`.
 */
enum LegalMatriculeFormat
{
    case Raw;
    case Masked;
}
