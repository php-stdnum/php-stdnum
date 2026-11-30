<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

/** National GB VAT canonical, masked and bounded grouped presentation. */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
