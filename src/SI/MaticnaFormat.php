<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI;

/** Canonical ten-position text or complete redaction. */
enum MaticnaFormat
{
    case Raw;
    case Masked;
}
