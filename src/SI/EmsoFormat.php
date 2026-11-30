<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI;

/**
 * Presentation formats for {@see Emso::format()}.
 *
 * `Raw` is the canonical 13-digit string; `Masked` hides the leading `DDMMYYY`
 * birth-date digits, keeping the region + serial + check digit as `*******RRSSSK`.
 */
enum EmsoFormat
{
    case Raw;
    case Masked;
}
