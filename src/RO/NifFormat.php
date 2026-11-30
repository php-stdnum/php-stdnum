<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO;

/**
 * Presentation formats for {@see Nif::format()}.
 *
 * `Raw` is the canonical 13-digit string; `Masked` keeps only the fixed `9000`
 * prefix and hides the nine tax-authority-assigned digits; `Separated` groups the
 * number by the fields the authority defines (`9 000 123456789`).
 */
enum NifFormat
{
    case Raw;
    case Masked;
    case Separated;
}
