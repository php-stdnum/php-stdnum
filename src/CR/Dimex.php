<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CR;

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
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Costa Rican migration register identifier (docs/reference/cr.md#cr-dimex-provenance).
 *
 * [CORROBORATED:cr-dimex-historical-width] The earlier DGME model and CIAT country response document thirteen digits.
 * [UNSOURCED:cr-dimex-allocation] The modern tax field does not specify a universal SINPE control.
 *
 * @see https://www.hacienda.go.cr/docs/ANEXOS_Y_ESTRUCTURAS_V4.4.pdf
 */
#[NumberType(iso: Iso::CR, kind: Kind::Person, name: 'Costa Rican foreign-resident identification number', localName: 'Documento de Identidad Migratorio para Extranjeros', abbreviation: 'DIMEX', additionalKinds: [Kind::Tax], id: 'cr.dimex')]
final readonly class Dimex implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = DimexFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidDimexException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidDimexException::invalidFormat($value);
        }
        $width = strlen($value);
        if ($width < 11 || $width > 13) {
            throw InvalidDimexException::invalidLength($value);
        }
        // Hacienda excludes a leading zero from both filing widths. Its rule
        // does not cover the earlier thirteen-position migration document.
        if ($width !== 13 && $value[0] === '0') {
            throw InvalidDimexException::invalidFormat($value);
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
        } catch (InvalidDimexException) {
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
        } catch (InvalidDimexException $exception) {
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
        $body = sprintf('1840%06d', Fake::rng($seed)->nextInt(1, 999_999));
        $pair = Weighted::sum($body, [7, 3, 1, 7, 3, 1, 7, 3, 1, 7]) % 37;

        return new static($body.sprintf('%02d', $pair));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('DIMEX has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] DimexFormat $format = DimexFormat::Raw): string
    {
        return match ($format) {
            DimexFormat::Raw => $this->value(),
            DimexFormat::Masked => Mask::window($this->value()),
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
