<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EU\Internal;

use DateTimeImmutable;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\InvalidReason;
use Stdnum\EU\NaceFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;

/** @internal Shared operations of the two immutable NACE editions (docs/reference/eu.md#eu-nace-classification). */
trait NaceValue
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NaceFormat::class;

    public readonly string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $exception = self::EXCEPTION;
        if (InputBound::exceeds($value)) {
            throw $exception::inputTooLarge($value);
        }
        if (preg_match('/\A(?:[A-Z]+|[0-9]+(?:\.[0-9]+)?)\z/D', $value) !== 1) {
            throw new $exception($value, GenericInvalidReason::InvalidFormat, 'Expected a section letter or a numeric NACE code in annex notation.');
        }
        if (preg_match('/\A(?:[A-Z]|[0-9]{2}(?:\.[0-9]{1,2})?)\z/D', $value) !== 1) {
            throw new $exception($value, GenericInvalidReason::InvalidLength, 'The NACE code has the wrong width for its hierarchy level.');
        }
        if (! array_key_exists($value, NaceCatalog::table(self::class))) {
            throw new $exception($value, GenericInvalidReason::InvalidComponent, 'The code has no entry in the selected NACE edition.');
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

    /** One draw over all four levels in the frozen annex's publication order. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $codes = array_keys(NaceCatalog::table(self::class));
        $index = Fake::rng($seed)->nextInt(0, count($codes) - 1);

        return new static((string) $codes[$index]);
    }

    /** @return 'section'|'division'|'group'|'class' */
    public function level(): string
    {
        return match (strlen($this->value)) {
            1 => 'section',
            2 => 'division',
            4 => 'group',
            default => 'class',
        };
    }

    public function parentCode(): ?string
    {
        return NaceCatalog::table(self::class)[$this->value];
    }

    /** English heading from this edition's legal annex. */
    public function label(): string
    {
        /** @var array<int|string, string> $labels */
        $labels = NaceCatalog::table(self::class, labels: true);

        return $labels[$this->value];
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] NaceFormat $format = NaceFormat::Raw): string
    {
        return match ($format) {
            NaceFormat::Raw => $this->value,
            NaceFormat::Masked => Mask::window($this->value),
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
