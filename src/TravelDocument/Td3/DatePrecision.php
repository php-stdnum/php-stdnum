<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\TravelDocument\Td3;

/** Precision of the six encoded positions; Complete still has no century. */
enum DatePrecision
{
    case Complete;
    case Partial;
    case Unknown;
}
