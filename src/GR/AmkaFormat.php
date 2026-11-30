<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GR;

/**
 * Presentation formats for {@see Amka::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` hides the six date-encoding
 * digits and keeps the trailing four-digit serial + check digit as `******SSSSC`.
 */
enum AmkaFormat
{
    case Raw;
    case Masked;
}
