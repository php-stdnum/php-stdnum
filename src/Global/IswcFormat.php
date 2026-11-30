<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum IswcFormat
{
    case Raw;
    case Masked;
    case Separated;
    case Printed;
}
