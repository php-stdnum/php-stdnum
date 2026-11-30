<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum;

use RuntimeException;

/**
 * A data file the library ships under `resources/` is missing, unreadable or does
 * not return an array.
 *
 * This is an installation defect — a partial checkout, or a deployment step that
 * pruned `resources/` — and never an answer about the input: the operation that
 * needed the file cannot tell whether a value is valid. It is therefore thrown even
 * from the entry points that otherwise never throw (`tryParse()`, `isValid()`,
 * `check()`, `detect()`), because returning a verdict there would be a guess
 * (docs/development/architecture.md#portability-and-shared-primitives). `$path` names the file.
 */
final class MissingResourceException extends RuntimeException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct(sprintf(
            'php-stdnum cannot read its bundled data file %s; the installation is incomplete or damaged. Reinstall the php-stdnum/php-stdnum package.',
            $path,
        ));
    }
}
