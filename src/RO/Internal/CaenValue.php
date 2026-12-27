<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Internal;

use DateTimeImmutable;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\InvalidReason;
use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;
use Stdnum\RO\CaenFormat;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;

/** @internal Shared operations of the two Romanian national class catalogs (docs/reference/ro.md#ro-caen-classification). */
trait CaenValue
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = CaenFormat::class;

    public readonly string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $exception = self::EXCEPTION;
        if (InputBound::exceeds($value)) {
            throw $exception::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw new $exception($value, GenericInvalidReason::InvalidFormat, 'Expected an undotted Romanian CAEN class in ASCII digits.');
        }
        if (strlen($value) !== 4) {
            throw new $exception($value, GenericInvalidReason::InvalidLength, 'A CAEN class requires four digits.');
        }
        if (! isset(CaenCatalog::classes(self::NACE)[$value])) {
            throw new $exception($value, GenericInvalidReason::InvalidComponent, 'The class has no entry in the selected Romanian edition.');
        }
        $this->value = $value;
    }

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
        } catch (InvalidNumberException $error) {
            return $error->reason;
        }
    }

    /** @return list<Corroboration> Membership in the selected edition's official annex. */
    public static function corroboration(): array
    {
        return [Corroboration::RegionTable];
    }

    /** One draw over the four-digit national classes in ascending code order. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $codes = array_values(CaenCatalog::classes(self::NACE));
        $index = Fake::rng($seed)->nextInt(0, count($codes) - 1);

        return new static($codes[$index]);
    }

    /** Romanian heading from this edition's legal annex. */
    public function label(): string
    {
        return CaenCatalog::labels(self::LABELS)[$this->value];
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] CaenFormat $format = CaenFormat::Raw): string
    {
        return match ($format) {
            CaenFormat::Raw => $this->value,
            CaenFormat::Masked => Mask::window($this->value),
        };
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
