<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PE;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Algorithm\Weighted;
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
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/** Peruvian taxpayer number and SUNAT's eleven-digit receipt control (docs/reference/pe.md#pe-ruc-provenance). */
#[NumberType(iso: Iso::PE, kind: Kind::Tax, name: 'Peruvian taxpayer registration number', localName: 'Registro Único de Contribuyentes', abbreviation: 'RUC', additionalKinds: [Kind::Person, Kind::Company], id: 'pe.ruc')]
final readonly class Ruc implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use SerializesIdentifier;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidRucException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidRucException::invalidFormat($value);
        }
        if (strlen($value) !== 11) {
            throw InvalidRucException::invalidLength($value);
        }
        if (self::checkDigit($value) !== $value[10]) {
            throw InvalidRucException::invalidChecksum($value);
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
        } catch (InvalidRucException) {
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
        } catch (InvalidRucException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Generate the legal-entity prefix, eight serial digits and the SUNAT control. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $serial = Fake::rng($seed)->nextInt(0, 99_999_999);
        $body = '20'.str_pad((string) $serial, 8, '0', STR_PAD_LEFT);

        return new static($body.self::checkDigit($body));
    }

    private static function checkDigit(#[\SensitiveParameter] string $body): string
    {
        $sum = Weighted::sum($body, [5, 4, 3, 2, 7, 6, 5, 4, 3, 2]);

        return (string) ((11 - $sum % 11) % 10);
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Ruc has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] RucFormat $format = RucFormat::Raw): string
    {
        return match ($format) {
            RucFormat::Raw => $this->value(),
            RucFormat::Masked => Mask::window($this->value()),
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
