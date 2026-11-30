<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

use InvalidArgumentException;

/** Native serialization that restores an identifier only by validating its text again.
 *
 * @internal
 */
trait SerializesIdentifier
{
    /** @return array{value: string} */
    public function __serialize(): array
    {
        return ['value' => $this->compact()];
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        if (! is_string($data['value'] ?? null)) {
            throw new InvalidArgumentException('Serialized identifier requires a string value.');
        }
        $this->__construct($data['value']);
    }
}
