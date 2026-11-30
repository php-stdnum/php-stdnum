<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE;

enum OgmVcsFormat
{
    case Raw;
    case Masked;
    case Separated;
}
