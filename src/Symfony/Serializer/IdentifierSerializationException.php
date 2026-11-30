<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\Serializer;

use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

/** A translated boundary failure with stable reason and no input-bearing cause. */
final class IdentifierSerializationException extends NotNormalizableValueException
{
    /** @param list<string>|null $expectedInputTypes */
    public function __construct(
        public readonly string $type,
        public readonly string $reason,
        string $message,
        #[\SensitiveParameter] private readonly ?string $propertyPath = null,
        private readonly ?array $expectedInputTypes = null,
    ) {
        parent::__construct($message);
    }

    public function getPath(): ?string
    {
        return $this->propertyPath;
    }

    /** @return list<string>|null */
    public function getExpectedTypes(): ?array
    {
        return $this->expectedInputTypes;
    }
}
