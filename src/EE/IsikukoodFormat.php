<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EE;

/**
 * Presentation formats for {@see Isikukood::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` hides every digit.
 */
enum IsikukoodFormat
{
    case Raw;
    case Masked;
}
