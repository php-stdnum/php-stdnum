<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

/** Canonical nine digits, seven middle digits masked, or 3-3-3 hyphens. */
enum SinFormat
{
    case Raw;
    case Masked;
    case Separated;
}
