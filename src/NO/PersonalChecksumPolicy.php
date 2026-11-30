<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO;

/**
 * Mathematical formation policy, never an assertion about assignment or status.
 * No clock or presumed birth year selects a policy.
 */
enum PersonalChecksumPolicy
{
    /** Historical controls plus the documented expansion for new 2032 assignments. */
    case Structural;

    /** Only the historical equations; no historical allocation or existence claim. */
    case Legacy;
}
