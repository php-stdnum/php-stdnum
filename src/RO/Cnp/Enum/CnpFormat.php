<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Enum;

enum CnpFormat: string
{
    case Raw = 'raw';
    case Masked = 'masked';
    case Separated = 'separated';
}
