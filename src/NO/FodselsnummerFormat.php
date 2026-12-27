<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO;

/** Canonical eleven digits, or one asterisk per digit. */
enum FodselsnummerFormat
{
    case Raw;
    case Masked;
}
