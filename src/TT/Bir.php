<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\TT;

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

/** Trinidad and Tobago Board of Inland Revenue file number (docs/reference/tt.md#tt-bir-provenance). */
#[NumberType(iso: Iso::TT, kind: Kind::Tax, name: 'Trinidad and Tobago Board of Inland Revenue file number', localName: 'Board of Inland Revenue file number', abbreviation: 'BIR', additionalKinds: [Kind::Company, Kind::Person], id: 'tt.bir')]
final readonly class Bir implements Fakeable, Detectable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = BirFormat::class;

    private SensitiveParameterValue $number;

    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        return new self((string) Fake::rng($seed)->nextInt(1000000, 9999999));
    }

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidBirException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidBirException::invalidFormat($value);
        }
        if (strlen($value) === 7) {
            $value = '000'.$value;
        }
        if (strlen($value) !== 10) {
            throw InvalidBirException::invalidLength($value);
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
        } catch (InvalidBirException) {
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
        } catch (InvalidBirException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Trinidad and Tobago Board of Inland Revenue file number has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] BirFormat $format = BirFormat::Raw): string
    {
        return match ($format) {
            BirFormat::Raw => $this->value(),
            BirFormat::Masked => Mask::window($this->value()),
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
