<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IS;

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
 * Icelandic VAT registration number (docs/reference/is.md#is-vsk-provenance).
 *
 * @see https://www.skatturinn.is/media/krofulysing/krofulysing_2026_samsett.pdf
 */
#[NumberType(iso: Iso::IS, kind: Kind::Vat, name: 'Icelandic VAT registration number', localName: 'Virðisaukaskattsnúmer', abbreviation: 'VSK', additionalKinds: [Kind::Tax, Kind::Company, Kind::Person], id: 'is.vsk')]
final readonly class Vsk implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = VskFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidVskException::inputTooLarge($value);
        }
        $canonical = str_starts_with($value, 'IS') ? substr($value, 2) : $value;
        if (! ctype_digit($canonical)) {
            throw InvalidVskException::invalidFormat($value);
        }
        $length = strlen($canonical);
        if ($length < 5 || $length > 6) {
            throw InvalidVskException::invalidLength($value);
        }
        $this->number = new SensitiveParameterValue($canonical);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidVskException) {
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
        } catch (InvalidVskException $exception) {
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
        return new static(sprintf('%06d', Fake::rng($seed)->nextInt(0, 999_999)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('VSK has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] VskFormat $format = VskFormat::Raw): string
    {
        return match ($format) {
            VskFormat::Raw => $this->value(),
            VskFormat::Masked => Mask::window($this->value()),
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
