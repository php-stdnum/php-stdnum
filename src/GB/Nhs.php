<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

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

/** NHS patient number in its ten-digit representation (docs/reference/gb.md#gb-nhs-provenance). */
#[NumberType(iso: Iso::GB, kind: Kind::Person, name: 'NHS Number', abbreviation: 'NHS', id: 'gb.nhs')]
final readonly class Nhs implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NhsFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidNhsException::inputTooLarge($value);
        }
        if (ctype_digit($value)) {
            $number = $value;
        } elseif (preg_match('/\A[0-9]{3}([ -])[0-9]{3}\1[0-9]{4}\z/D', $value) === 1) {
            $number = str_replace([' ', '-'], '', $value);
        } else {
            throw InvalidNhsException::invalidFormat($value);
        }
        if (strlen($number) !== 10) {
            throw InvalidNhsException::invalidLength($value);
        }
        if (self::control($number) !== (int) $number[9]) {
            throw InvalidNhsException::invalidChecksum($value);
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
        } catch (InvalidNhsException) {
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
        } catch (InvalidNhsException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** A structural number in the NHS England synthetic 999 series for offline tests. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        do {
            $body = sprintf('999%06d', $rng->nextInt(0, 999999));
            $check = self::control($body);
        } while ($check === 10);

        return new static($body.$check);
    }

    private static function control(#[\SensitiveParameter] string $number): int
    {
        return (11 - Weighted::sum($number, [10, 9, 8, 7, 6, 5, 4, 3, 2]) % 11) % 11;
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('NHS number has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] NhsFormat $format = NhsFormat::Raw): string
    {
        return match ($format) {
            NhsFormat::Raw => $this->value(),
            NhsFormat::Masked => Mask::window($this->value()),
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
