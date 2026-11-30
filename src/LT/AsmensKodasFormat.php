<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LT;

/**
 * Presentation formats for {@see AsmensKodas::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` keeps the leading
 * century/sex digit and the trailing serial + check digit while hiding the
 * middle six digits as `G******SSSC`.
 */
enum AsmensKodasFormat
{
    case Raw;
    case Masked;
}
