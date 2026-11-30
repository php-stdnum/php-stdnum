<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

/** ISO 15706-2:2023 §§4.4–4.6 numerical classes; never registration status. */
enum VisanVersionKind
{
    case None;
    case Public;
    case Private;
}
