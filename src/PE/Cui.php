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
 * Peruvian personal identification code (docs/reference/pe.md#pe-cui-provenance).
 *
 * @see https://www.reniec.gob.pe/portal/detalleNota.htm?nota=243
 */
#[NumberType(iso: Iso::PE, kind: Kind::Person, name: 'Peruvian personal identification code', localName: 'Código Único de Identificación', abbreviation: 'CUI', id: 'pe.cui')]
final readonly class Cui implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = CuiFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidCuiException::inputTooLarge($value);
        }
        if (ctype_digit($value)) {
            if (strlen($value) !== 8) {
                throw InvalidCuiException::invalidLength($value);
            }
        } elseif (preg_match('/\A[0-9]{8}(?:[A-Z]|-[0-9A-Z])\z/D', $value) !== 1) {
            throw InvalidCuiException::invalidFormat($value);
        }
        $this->number = new SensitiveParameterValue(substr($value, 0, 8));
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidCuiException) {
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
        } catch (InvalidCuiException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** The eight-position CUI without the separate verifier. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        return new static(sprintf('%08d', Fake::rng($seed)->nextInt(0, 99_999_999)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Código Único de Identificación has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] CuiFormat $format = CuiFormat::Raw): string
    {
        return match ($format) {
            CuiFormat::Raw => $this->value(),
            CuiFormat::Masked => Mask::window($this->value()),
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
