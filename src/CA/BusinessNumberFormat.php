<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

/** Canonical nine-digit text or shared first/last-character masking. */
enum BusinessNumberFormat
{
    case Raw;
    case Masked;
}
