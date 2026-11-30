<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\ES;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical 9-character string; `Masked` hides the middle seven
 * characters, keeping the leading type character and the trailing control;
 * `Separated` sets the control character off with a dash (`NNNNNNNN-C`), the
 * familiar DNI presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
