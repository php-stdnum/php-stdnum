<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

/** Native presentation of {@see Ein}; Masked hides every digit. */
enum EinFormat
{
    case Raw;
    case Masked;
    case Separated;
}
