<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\ZA;

enum EnterpriseRegistrationNumberFormat
{
    case Raw;
    case Separated;
    case Masked;
}
