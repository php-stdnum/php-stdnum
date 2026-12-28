<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MT;

/**
 * Presentation formats for {@see IdentityCard::format()}.
 *
 * `Raw` is the canonical seven-digits-plus-letter string; `Masked` hides every
 * character.
 */
enum IdentityCardFormat
{
    case Raw;
    case Masked;
}
