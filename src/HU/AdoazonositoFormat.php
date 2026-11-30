<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\HU;

/**
 * Presentation formats for {@see Adoazonosito::format()}.
 *
 * `Raw` is the canonical 10-digit string; `Masked` keeps the leading `8` marker
 * and the trailing serial + check digit while hiding the five date-encoding
 * digits as `8*****SSSC`.
 */
enum AdoazonositoFormat
{
    case Raw;
    case Masked;
}
