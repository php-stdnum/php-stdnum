<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Attribute\GlobalNumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Dun & Bradstreet business-location identifier (docs/reference/international.md#global-duns-provenance).
 * [UNSOURCED:global-duns-historical-control] Issue period cannot be inferred from the field.
 */
#[GlobalNumberType(kind: Kind::Company, name: 'Dun & Bradstreet D-U-N-S Number', abbreviation: 'D-U-N-S', id: 'global.duns')]
final readonly class Duns implements Detectable, Fakeable, Formattable, SensitiveIdentifier, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = DunsFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidDunsException::inputTooLarge($value);
        }
        if (preg_match('/\A[0-9]{2}-[0-9]{3}-[0-9]{4}\z/D', $value) === 1) {
            $value = str_replace('-', '', $value);
        }
        if (! ctype_digit($value)) {
            throw InvalidDunsException::invalidFormat($value);
        }
        if (strlen($value) !== 9) {
            throw InvalidDunsException::invalidLength($value);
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
        } catch (InvalidDunsException) {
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
        } catch (InvalidDunsException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** Lexical fixtures omit the historical subscriber-internal block (docs/reference/international.md#global-duns-provenance). */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $digits = Fake::rng($seed)->nextInt(1_000_000, 999_999_999);

        return new static(str_pad((string) $digits, 9, '0', STR_PAD_LEFT));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('D-U-N-S Number has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] DunsFormat $format = DunsFormat::Raw): string
    {
        $value = $this->value();

        return match ($format) {
            DunsFormat::Raw => $value,
            DunsFormat::Masked => Mask::window($value),
            DunsFormat::Separated => substr($value, 0, 2).'-'.substr($value, 2, 3).'-'.substr($value, 5),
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
