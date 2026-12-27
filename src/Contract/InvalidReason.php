<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

/**
 * Marker implemented by every validation-reason enum.
 *
 * Reason enums stay flat — no subclass hierarchy: the shared
 * {@see \Stdnum\GenericInvalidReason} covers common failures, and a number with
 * domain-specific failure modes declares its own flat enum implementing this
 * interface. The active reason is carried on
 * {@see \Stdnum\InvalidNumberException::$reason}.
 *
 * Every reason in this library is a string-backed enum. Its value is the
 * machine-readable code. Use the same form for a reason of your own.
 * {@see \Stdnum\Localization\ValidationMessages} shows its general message for it.
 */
interface InvalidReason
{
}
