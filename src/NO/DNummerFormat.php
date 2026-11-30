<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO;

/** Canonical eleven digits preserving the D marker, or first/last masking. */
enum DNummerFormat
{
    case Raw;
    case Masked;
}
