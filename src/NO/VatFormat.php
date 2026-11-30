<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO;

/** Canonical nine digits plus MVA, masked core plus MVA, or ### ### ### MVA. */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
