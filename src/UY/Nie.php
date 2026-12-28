<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\UY;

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

/** Uruguayan foreign individual taxpayer identification number (docs/reference/uy.md#uy-nie-provenance). */
#[NumberType(iso: Iso::UY, kind: Kind::Tax, name: 'Uruguayan foreign individual taxpayer identification number', localName: 'Número de Identificación de Extranjero', abbreviation: 'NIE', additionalKinds: [Kind::Person], id: 'uy.nie')]
final readonly class Nie implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NieFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidNieException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidNieException::invalidFormat($value);
        }
        if (strlen($value) !== 9) {
            throw InvalidNieException::invalidLength($value);
        }
        if ($value[0] !== '9') {
            throw InvalidNieException::invalidComponent($value);
        }
        $this->number = new SensitiveParameterValue($value);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidNieException) {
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
        } catch (InvalidNieException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** Foreign-person field starting with 9 and closing with an opaque digit. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static(sprintf('9%07d%d', $rng->nextInt(0, 9_999_999), $rng->nextInt(0, 9)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Nie has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] NieFormat $format = NieFormat::Raw): string
    {
        return match ($format) {
            NieFormat::Raw => $this->value(),
            NieFormat::Masked => Mask::window($this->value()),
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
