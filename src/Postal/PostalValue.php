<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Postal;

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\InvalidReason;
use Stdnum\InvalidNumberException;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;

/**
 * Common Tier-0 surfaces for country-specific postal codes. The constructor of
 * each final value object validates its own grammar and stores canonical text.
 *
 * @internal
 */
trait PostalValue
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = PostalFormat::class;

    public readonly string $value;

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidNumberException) {
            return null;
        }
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return self::tryParse($value) !== null;
    }

    public static function check(#[\SensitiveParameter] string $value): ?InvalidReason
    {
        try {
            new self($value);

            return null;
        } catch (InvalidNumberException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Syntax alone supplies no independent corroboration. */
    public static function corroboration(): array
    {
        return [];
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
