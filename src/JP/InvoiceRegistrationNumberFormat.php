<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\JP;

enum InvoiceRegistrationNumberFormat
{
    case Raw;
    case Masked;
    case Separated;
}
