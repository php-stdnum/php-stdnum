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
use Stdnum\Algorithm\Luhn;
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

/** Integrated Circuit Card Identifier (complete SIM or profile number). See global.iccid for its source and scope. */
#[GlobalNumberType(kind: Kind::Object, name: 'Integrated Circuit Card Identifier (complete SIM or profile number)', abbreviation: 'ICCID', id: 'global.iccid')]
final readonly class Iccid implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = IccidFormat::class;

    /** GSMA SGP.23-3 v3.1, Annex A.1 test profile identifiers 1 and 2. */
    private const array TEST_PROFILES = ['8929901012345678905', '8929901023456789019'];

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidIccidException::inputTooLarge($value);
        }
        // GSMA's non-swapped interface text permits one padding nibble after 19 digits.
        if (preg_match('/\A[0-9]{19}F\z/D', $value) === 1) {
            $value = substr($value, 0, 19);
        }
        if (! ctype_digit($value)) {
            throw InvalidIccidException::invalidFormat($value);
        }
        if (strlen($value) < 6 || strlen($value) > 20) {
            throw InvalidIccidException::invalidLength($value);
        }
        if (! str_starts_with($value, '89')) {
            throw InvalidIccidException::invalidComponent($value);
        }
        if (! Luhn::isValid($value)) {
            throw InvalidIccidException::invalidChecksum($value);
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
        } catch (InvalidIccidException) {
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
        } catch (InvalidIccidException $exception) {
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
        return new static(self::TEST_PROFILES[Fake::rng($seed)->nextInt(0, 1)]);
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Iccid has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] IccidFormat $format = IccidFormat::Raw): string
    {
        return match ($format) {
            IccidFormat::Raw => $this->value(),
            IccidFormat::Masked => Mask::window($this->value()),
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
