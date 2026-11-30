<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AT;

/**
 * Presentation formats for {@see Vnr::format()}.
 *
 * `Raw` is the canonical 10-digit string; `Masked` keeps the leading serial +
 * check digit and hides the six (usually date-encoding) digits as `SSSK******`.
 */
enum VnrFormat
{
    case Raw;
    case Masked;
}
