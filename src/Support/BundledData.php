<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

use Stdnum\MissingResourceException;

/**
 * @internal
 *
 * Loads a PHP data file the library ships under `resources/` (the registry
 * manifest, the Belfiore table). A file that is missing, unreadable or does not
 * return an array is reported as a {@see MissingResourceException} naming it —
 * never as PHP's `require` error, and never as an empty table that would make
 * every lookup answer "no" (docs/development/architecture.md#portability-and-shared-primitives). A file PHP cannot parse is a broken
 * installation this helper does not defend against: `require` raises PHP's own
 * `ParseError`.
 */
final class BundledData
{
    /**
     * @return array<mixed>
     */
    public static function table(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new MissingResourceException($path);
        }

        /** @var mixed $data */
        $data = require $path;
        if (! is_array($data)) {
            throw new MissingResourceException($path);
        }

        return $data;
    }
}
