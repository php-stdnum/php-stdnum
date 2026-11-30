<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum Isbn13Format
{
    case Raw;
    case Masked;
}
