<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CZ;

/** Canonical eight-digit text or complete redaction. */
enum IcoFormat
{
    case Raw;
    case Masked;
}
