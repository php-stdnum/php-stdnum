<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum;

/** International scheme identity, separate from ISO country jurisdictions (docs/development/architecture.md#registry-and-detection). */
enum Scheme: string
{
    case Global = 'global';
}
