<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

/** Ten-digit core, one asterisk per digit, or editable five-plus-five grouping. */
enum UtrFormat
{
    case Raw;
    case Masked;
    case Separated;
}
