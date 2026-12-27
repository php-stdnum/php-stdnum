<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

/** Raw canonical text, one asterisk per character, or AB 12 34 56 A. */
enum NinoFormat
{
    case Raw;
    case Masked;
    case Separated;
}
