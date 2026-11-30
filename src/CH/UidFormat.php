<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

/** Canonical CHE text, masked numeric body, or CHE-###.###.###. */
enum UidFormat
{
    case Raw;
    case Masked;
    case Separated;
}
