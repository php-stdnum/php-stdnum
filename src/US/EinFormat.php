<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

/** Native presentation of {@see Ein}; Masked reveals only the two endpoints. */
enum EinFormat
{
    case Raw;
    case Masked;
    case Separated;
}
