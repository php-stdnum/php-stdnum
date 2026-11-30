<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum SepaCreditorIdentifierFormat
{
    case Raw;
    case Masked;
}
