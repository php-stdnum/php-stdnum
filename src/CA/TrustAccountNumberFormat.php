<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

/** Canonical T########, first/last-character masking, or printed T##-####-##. */
enum TrustAccountNumberFormat
{
    case Raw;
    case Masked;
    case Separated;
}
