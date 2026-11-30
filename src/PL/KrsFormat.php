<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL;

/** Canonical eight-digit text or complete redaction. */
enum KrsFormat
{
    case Raw;
    case Masked;
}
