<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum;

use DateTimeImmutable;
use Stdnum\Detection\CandidateList;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;

/**
 * The library facade.
 *
 * `Stdnum::detect()` identifies which registered number type(s) a value
 * validates as, within a **required** {@see Scope}, ranked by corroboration
 * depth. The scope has no default: a call without one is a
 * type error, never a silent "detect across everything".
 *
 * Pass `now` to pin the temporal reference for the date-bearing candidates
 * (future-date rejection, sliding-window centuries) — the detector reads it once
 * and threads it to every such candidate, so a scan is a pure function of it
 * (default: current UTC time).
 */
final class Stdnum
{
    public static function detect(#[\SensitiveParameter] string $value, #[\SensitiveParameter] Scope $scope, ?DateTimeImmutable $now = null): CandidateList
    {
        return (new Detector())->detect($value, $scope, $now);
    }
}
