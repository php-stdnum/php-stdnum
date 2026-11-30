<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\Contract\SensitiveIdentifier;

/** Preserve an explicit civil reference day when validating the restored value.
 *
 * @internal
 */
trait SerializesDatedIdentifier
{
    private readonly ?string $validationDay;

    /** @return array{value: string, day: ?string} */
    public function __serialize(): array
    {
        return ['value' => $this->compact(), 'day' => $this->validationDay];
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        $this->__construct(self::restoredValue($data), self::restoredReference($data));
    }

    /** @param array<array-key, mixed> $data */
    private static function restoredValue(#[\SensitiveParameter] array $data): string
    {
        // Earlier payloads of the identifiers without a sensitive marker held their properties and no reference day.
        if (! is_string($data['value'] ?? null) || (! array_key_exists('day', $data) && is_a(self::class, SensitiveIdentifier::class, true))) {
            throw new InvalidArgumentException('Serialized identifier requires its value and reference day.');
        }

        return $data['value'];
    }

    /** @param array<array-key, mixed> $data */
    private static function restoredReference(#[\SensitiveParameter] array $data): ?DateTimeImmutable
    {
        $day = $data['day'] ?? null;
        if ($day === null) {
            return null;
        }
        if (! is_string($day) || preg_match('/\A([+-][0-9]{4,})-([0-9]{2})-([0-9]{2})\z/D', $day, $parts) !== 1) {
            throw new InvalidArgumentException('Invalid serialized identifier reference day.');
        }
        $reference = (new DateTimeImmutable('1970-01-01', new DateTimeZone('UTC')))
            ->setDate((int) $parts[1], (int) $parts[2], (int) $parts[3]);
        if ($reference->format('X-m-d') !== $day) {
            throw new InvalidArgumentException('Invalid serialized identifier reference day.');
        }

        return $reference;
    }
}
