<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CZ;

/**
 * Presentation formats for {@see Rc::format()}.
 *
 * `Raw` is the canonical digit string (9 or 10 digits); `Masked` hides the
 * birth-date digits, keeping the serial as `******…`; `Separated` groups the
 * number as `YYMMDD/SSS(S)`, the standard Czech presentation with the slash.
 */
enum RcFormat
{
    case Raw;
    case Masked;
    case Separated;
}
