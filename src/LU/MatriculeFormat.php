<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LU;

/**
 * Presentation formats for {@see Matricule::format()}.
 *
 * `Raw` is the canonical 13-digit string; `Masked` hides the eight date-encoding
 * digits while keeping the trailing serial + two check digits as `********SSSC1C2`.
 */
enum MatriculeFormat
{
    case Raw;
    case Masked;
}
