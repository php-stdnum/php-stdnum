<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\PartitaIva\Enum;

/**
 * Presentation formats for {@see \Stdnum\IT\PartitaIva\PartitaIva::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` hides the sequential
 * taxpayer id; `Separated` groups the fields as `TTTTTTT OOO C` (7-digit
 * taxpayer id, 3-digit office code, 1 check digit).
 */
enum PartitaIvaFormat
{
    case Raw;
    case Masked;
    case Separated;
}
