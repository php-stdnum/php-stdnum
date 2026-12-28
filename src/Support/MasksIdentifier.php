<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

/** @internal Shared by types with a native Masked format. */
trait MasksIdentifier
{
    /** @throws \InvalidArgumentException for an invalid pattern or one that exposes the entire value. */
    public function mask(#[\SensitiveParameter] ?string $pattern = null): string
    {
        return $pattern === null
            ? $this->format(self::MASK_FORMAT::Masked)
            : Mask::apply($this->compact(), $pattern);
    }
}
