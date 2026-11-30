<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EE;

/**
 * Presentation formats for {@see Isikukood::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` keeps the leading
 * century/sex digit and the trailing serial + check digit while hiding the birth
 * date as `G******SSSC`.
 */
enum IsikukoodFormat
{
    case Raw;
    case Masked;
}
