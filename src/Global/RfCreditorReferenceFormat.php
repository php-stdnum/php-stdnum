<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum RfCreditorReferenceFormat
{
    case Raw;
    case Masked;
    case Separated;
}
