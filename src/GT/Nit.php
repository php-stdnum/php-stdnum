<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GT;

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

/** Guatemalan conventional taxpayer identification number (docs/reference/gt.md#gt-nit-provenance).
 *
 * @see https://portal.sat.gob.gt/portal/documentacion-tecnica-del-regimen-fel/
 */
#[NumberType(iso: Iso::GT, kind: Kind::Tax, name: 'Guatemalan conventional taxpayer identification number', localName: 'Número de Identificación Tributaria', abbreviation: 'NIT', additionalKinds: [Kind::Company, Kind::Person], id: 'gt.nit')]
final readonly class Nit implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NitFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidNitException::inputTooLarge($value);
        }
        $text = strtoupper(str_replace([' ', '.'], '', $value));
        if (preg_match('/\A(?:[0-9]+[-_]?)?[0-9K]\z/D', $text) !== 1) {
            throw InvalidNitException::invalidFormat($value);
        }
        $number = str_replace(['-', '_'], '', $text);
        $length = strlen($number);
        if ($length < 2 || $length > 12) {
            throw InvalidNitException::invalidLength($value);
        }
        $this->number = new SensitiveParameterValue($number);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidNitException) {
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
        } catch (InvalidNitException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** Seven-digit body with a lexical decimal or K suffix. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static(sprintf('%07d', $rng->nextInt(0, 9_999_999)).'0123456789K'[$rng->nextInt(0, 10)]);
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('NIT has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] NitFormat $format = NitFormat::Raw): string
    {
        return match ($format) {
            NitFormat::Raw => $this->value(),
            NitFormat::Masked => Mask::window($this->value()),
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
