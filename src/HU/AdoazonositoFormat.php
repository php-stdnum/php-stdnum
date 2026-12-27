<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\HU;

/**
 * Presentation formats for {@see Adoazonosito::format()}.
 *
 * `Raw` is the canonical 10-digit string; `Masked` hides every digit.
 */
enum AdoazonositoFormat
{
    case Raw;
    case Masked;
}
