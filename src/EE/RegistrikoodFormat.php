<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EE;

/** Canonical eight-digit text or complete redaction. */
enum RegistrikoodFormat
{
    case Raw;
    case Masked;
}
