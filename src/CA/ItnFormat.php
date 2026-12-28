<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

/** Canonical nine-digit text or one asterisk per digit. */
enum ItnFormat
{
    case Raw;
    case Masked;
}
