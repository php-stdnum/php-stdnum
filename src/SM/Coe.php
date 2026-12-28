<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SM;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * San Marino economic operator code (docs/reference/sm.md#sm-coe-provenance).
 *
 * @see https://www.gov.sm/
 */
#[NumberType(iso: Iso::SM, kind: Kind::Tax, name: 'San Marino economic operator code', localName: 'Codice operatore economico', abbreviation: 'COE', additionalKinds: [Kind::Company, Kind::Person], id: 'sm.coe')]
final readonly class Coe implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = CoeFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidCoeException::inputTooLarge($value);
        }
        $prefixed = str_starts_with($value, 'SM');
        $digits = $prefixed ? substr($value, 2) : $value;
        if (! ctype_digit($digits)) {
            throw InvalidCoeException::invalidFormat($value);
        }
        // The invoice code field can carry up to 28 places of left-padded numeric text.
        $significant = ltrim($digits, '0');
        if (strlen($digits) > ($prefixed ? 5 : 28) || strlen($significant) > 5) {
            throw InvalidCoeException::invalidLength($value);
        }
        $this->number = new SensitiveParameterValue('SM'.str_pad($significant, 5, '0', STR_PAD_LEFT));
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidCoeException) {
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
        } catch (InvalidCoeException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        // Published formatting examples from HUB-SM and the Finance Secretariat.
        return new static(['SM00123', 'SM01234'][Fake::rng($seed)->nextInt(0, 1)]);
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('COE has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] CoeFormat $format = CoeFormat::Raw): string
    {
        return match ($format) {
            CoeFormat::Raw => $this->value(),
            CoeFormat::Masked => Mask::window($this->value()),
        };
    }

    public function jsonSerialize(): string
    {
        return $this->format();
    }

    public function __toString(): string
    {
        return $this->format();
    }

    /** @return array<never, never> */
    public function __debugInfo(): array
    {
        return [];
    }
}
