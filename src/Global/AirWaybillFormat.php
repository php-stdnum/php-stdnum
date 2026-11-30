<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum AirWaybillFormat
{
    case Raw;
    case Masked;
    case Separated;
}
