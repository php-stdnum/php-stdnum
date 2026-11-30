<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum IbanFormat
{
    case Raw;
    case Masked;
    case Separated;
}
