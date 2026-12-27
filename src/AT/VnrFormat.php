<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AT;

/**
 * Presentation formats for {@see Vnr::format()}.
 *
 * `Raw` is the canonical 10-digit string; `Masked` hides every digit.
 */
enum VnrFormat
{
    case Raw;
    case Masked;
}
