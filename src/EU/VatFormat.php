<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EU;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical prefix + national number (`DE135792460`); `Separated`
 * sets the country prefix off from the national number with a space
 * (`DE 135792460`). The dispatcher formats uniformly across member states — it
 * does not reach into each national validator's own format vocabulary.
 */
enum VatFormat
{
    case Raw;
    case Separated;
}
