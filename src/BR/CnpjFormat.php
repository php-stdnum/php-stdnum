<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BR;

enum CnpjFormat
{
    case Raw;
    case Masked;
    case Separated;
}
