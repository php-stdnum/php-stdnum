<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LT;

/**
 * Presentation formats for {@see AsmensKodas::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` hides every digit.
 */
enum AsmensKodasFormat
{
    case Raw;
    case Masked;
}
