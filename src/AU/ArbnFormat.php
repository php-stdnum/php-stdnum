<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU;

/** Presentation formats for {@see Arbn::format()}. */
enum ArbnFormat
{
    case Raw;
    case Masked;
    case Separated;
}
