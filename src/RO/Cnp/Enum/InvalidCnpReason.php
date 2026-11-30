<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Enum;

use Stdnum\Contract\InvalidReason;

enum InvalidCnpReason: string implements InvalidReason
{
    case InvalidFormat = 'invalid_format';
    case InvalidGender = 'invalid_gender';
    case InvalidDate = 'invalid_date';
    case InvalidCounty = 'invalid_county';
    case DefunctCounty = 'defunct_county';
    case InvalidSequence = 'invalid_sequence';
    case InvalidChecksum = 'invalid_checksum';
}
