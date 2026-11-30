<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\ES;

/**
 * Presentation formats for {@see Dni::format()}.
 *
 * `Raw` is the canonical 9-character string; `Masked` hides the 7-digit body,
 * keeping the leading character and the check letter; `Separated` groups the
 * 8-character body and the check letter as `NNNNNNNN-C`.
 */
enum DniFormat
{
    case Raw;
    case Masked;
    case Separated;
}
