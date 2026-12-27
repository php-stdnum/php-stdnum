<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL;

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
 * Dutch education number (docs/reference/nl.md#nl-onderwijsnummer-provenance).
 *
 * @see https://www.duo.nl/zakelijk/images/programma-van-eisen-hoger-onderwijs.pdf
 */
#[NumberType(iso: Iso::NL, kind: Kind::Person, name: 'Dutch education number', localName: 'Onderwijsnummer', id: 'nl.onderwijsnummer')]
final readonly class Onderwijsnummer implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = OnderwijsnummerFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidOnderwijsnummerException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidOnderwijsnummerException::invalidFormat($value);
        }
        if (strlen($value) !== 9) {
            throw InvalidOnderwijsnummerException::invalidLength($value);
        }
        // DUO adds five to the terminal digit after reducing the body sum.
        if (Weighted::sum($value, [9, 8, 7, 6, 5, 4, 3, 2]) % 11 !== (int) $value[8] + 5) {
            throw InvalidOnderwijsnummerException::invalidChecksum($value);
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
        } catch (InvalidOnderwijsnummerException) {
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
        } catch (InvalidOnderwijsnummerException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $stem = sprintf('%07d', Fake::rng($seed)->nextInt(0, 9_999_999));
        $residue = Weighted::sum($stem, [9, 8, 7, 6, 5, 4, 3]) % 11;
        // A final body digit of 3 moves residues 0–4 into the representable interval 6–10.
        $last = $residue < 5 ? 3 : 0;

        return new static($stem.$last.($residue + 2 * $last - 5));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Dutch education number has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] OnderwijsnummerFormat $format = OnderwijsnummerFormat::Raw): string
    {
        return match ($format) {
            OnderwijsnummerFormat::Raw => $this->value(),
            OnderwijsnummerFormat::Masked => Mask::window($this->value()),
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
