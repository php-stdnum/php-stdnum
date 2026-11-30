<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AT;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical `U` + 8-digit string; `Masked` keeps the `U` and the
 * last two digits and hides the rest; `Separated` prepends the `AT` country code
 * (`ATU########`), the standard intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
