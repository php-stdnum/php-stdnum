<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MT;

/**
 * Presentation formats for {@see IdentityCard::format()}.
 *
 * `Raw` is the canonical seven-digits-plus-letter string; `Masked` hides the
 * seven digits (which encode the registration number and year) and keeps only the
 * trailing category letter as `*******L`.
 */
enum IdentityCardFormat
{
    case Raw;
    case Masked;
}
