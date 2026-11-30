<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU;

/** Presentation formats for {@see Abn::format()}. */
enum AbnFormat
{
    case Raw;
    case Masked;
    case Separated;
}
