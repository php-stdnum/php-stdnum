<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO;

/** Raw canonical text, first/last-character masking, or ### ### ###. */
enum OrganisasjonsnummerFormat
{
    case Raw;
    case Masked;
    case Separated;
}
