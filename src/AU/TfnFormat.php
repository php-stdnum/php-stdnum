<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU;

/** Exact width, first/last-only mask, or 3-3-2/3-3-3 space groups. */
enum TfnFormat
{
    case Raw;
    case Masked;
    case Separated;
}
