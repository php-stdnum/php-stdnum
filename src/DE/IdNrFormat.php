<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE;

/**
 * Presentation formats for {@see IdNr::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` hides all but the trailing
 * check digit; `Separated` groups the number as `XX XXX XXX XXX`, the standard
 * BZSt presentation.
 */
enum IdNrFormat
{
    case Raw;
    case Masked;
    case Separated;
}
