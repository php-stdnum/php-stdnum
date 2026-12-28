<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stdnum\US\Internal\Naics2022Catalog;
use Stringable;

/** US national industries in the 2022 North American Industry Classification System (docs/reference/us.md#us-naics-2022). */
#[NumberType(iso: Iso::US, kind: Kind::EconomicActivity, name: 'North American Industry Classification System, United States 2022', abbreviation: 'NAICS US 2022', id: 'us.naics_2022')]
final readonly class Naics2022 implements Detectable, Fakeable, Formattable, JsonSerializable, SemanticExtractor, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NaicsFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidNaics2022Exception::inputTooLarge($value);
        }
        if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            throw new InvalidNaics2022Exception($value, GenericInvalidReason::InvalidFormat, 'A US national industry code uses ASCII digits.');
        }
        if (strlen($value) !== 6) {
            throw new InvalidNaics2022Exception($value, GenericInvalidReason::InvalidLength, 'A US national industry code has six digits.');
        }
        if (! isset(Naics2022Catalog::members()[$value])) {
            throw new InvalidNaics2022Exception($value, GenericInvalidReason::InvalidComponent, 'The code has no US national industry in the 2022 NAICS edition.');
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
        } catch (InvalidNaics2022Exception) {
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
        } catch (InvalidNaics2022Exception $error) {
            return $error->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::RegionTable];
    }

    /** One draw among the 1,012 national industry codes in ascending order. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $codes = array_keys(Naics2022Catalog::members());
        $index = Fake::rng($seed)->nextInt(0, count($codes) - 1);

        return new static((string) $codes[$index]);
    }

    /** English title from the US Census Bureau's 2022 national list. */
    public function label(): string
    {
        return Naics2022Catalog::labels()[$this->value];
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] NaicsFormat $format = NaicsFormat::Raw): string
    {
        return match ($format) {
            NaicsFormat::Raw => $this->value,
            NaicsFormat::Masked => Mask::window($this->value),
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
