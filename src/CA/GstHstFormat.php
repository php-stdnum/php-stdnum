<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

/** Complete canonical account, numeric masking with RT context, or CRA spacing. */
enum GstHstFormat
{
    case Raw;
    case Masked;
    case Separated;
}
