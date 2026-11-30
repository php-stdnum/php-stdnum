<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT;

enum AicFormat
{
    case Raw;
    case Masked;
    case Base32;
}
