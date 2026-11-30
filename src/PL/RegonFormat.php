<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL;

/** Canonical text or complete redaction of a nine-/fourteen-digit REGON. */
enum RegonFormat
{
    case Raw;
    case Masked;
}
