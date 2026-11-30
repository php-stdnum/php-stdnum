<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

/** Canonical eight-character text, or first/last-character disclosure only. */
enum CompanyNumberFormat
{
    case Raw;
    case Masked;
}
