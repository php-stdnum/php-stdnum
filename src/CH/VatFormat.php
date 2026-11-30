<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

/** Canonical marked CHE text, masked numeric body, or CHE-###.###.### MWST. */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
