<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\CodiceFiscale\Enum;

/**
 * Presentation formats for {@see \Stdnum\IT\CodiceFiscale\CodiceFiscale::format()}.
 *
 * `Raw` is the canonical 16-character code; `Masked` hides the six
 * name-derived letters; `Separated` groups the logical fields
 * (surname · name · year · month · day · Belfiore · check).
 */
enum CodiceFiscaleFormat
{
    case Raw;
    case Masked;
    case Separated;
}
