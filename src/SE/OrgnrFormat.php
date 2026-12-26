<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE;

/** Canonical ten digits, complete redaction, six-four print, or 16-prefixed text. */
enum OrgnrFormat
{
    case Raw;
    case Masked;
    case Separated;
    case Long;
}
