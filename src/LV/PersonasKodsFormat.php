<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LV;

/**
 * Presentation formats for {@see PersonasKods::format()}.
 *
 * `Raw` is the canonical eleven-digit string; `Separated` inserts the
 * conventional `-` after the sixth digit (`DDMMYY-XNNNZ`); `Masked` hides the
 * first six digits (the birth date on the old form) as `******XNNNZ`.
 */
enum PersonasKodsFormat
{
    case Raw;
    case Separated;
    case Masked;
}
