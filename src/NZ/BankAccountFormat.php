<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NZ;

enum BankAccountFormat
{
    case Raw;
    case Masked;
}
