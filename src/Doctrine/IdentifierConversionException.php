<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Doctrine;

use Doctrine\DBAL\Types\ConversionException;

/** Safe boundary failure; retains neither input nor a native exception. */
final class IdentifierConversionException extends ConversionException
{
    public function __construct(
        public readonly string $type,
        public readonly string $direction,
        public readonly string $reason,
    ) {
        parent::__construct(sprintf('Identifier conversion failed (%s, %s, %s).', $type, $direction, $reason));
    }
}
