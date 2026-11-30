<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FI;

enum AssociationIdFormat
{
    case Raw;
    case Masked;
    case Grouped;
}
