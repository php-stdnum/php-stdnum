<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\Serializer;

use Symfony\Component\Serializer\Exception\InvalidArgumentException;

/** Configuration is distinct from invalid identifier data and contains no input. */
final class SerializationConfigurationException extends InvalidArgumentException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
