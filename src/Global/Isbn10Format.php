<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

enum Isbn10Format
{
    case Raw;
    case Masked;
}
