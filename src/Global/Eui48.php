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

/** IEEE OUI-based individual EUI-48. See global.eui48. */
#[GlobalNumberType(kind: Kind::Object, name: 'IEEE 48-bit Extended Unique Identifier', abbreviation: 'EUI-48', id: 'global.eui48')]
final readonly class Eui48 implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = Eui48Format::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidEui48Exception::inputTooLarge($value);
        }
        $value = strtoupper($value);
        // Consume punctuation only when the entire spelling is one recognized form.
        if (preg_match('/\A[0-9A-F]{2}([:-])(?:[0-9A-F]{2}\1){4}[0-9A-F]{2}\z/D', $value) === 1
            || preg_match('/\A[0-9A-F]{4}(?:\.[0-9A-F]{4}){2}\z/D', $value) === 1) {
            $value = str_replace(['-', ':', '.'], '', $value);
        }
        if (! ctype_xdigit($value)) {
            throw InvalidEui48Exception::invalidFormat($value);
        }
        if (strlen($value) !== 12) {
            throw InvalidEui48Exception::invalidLength($value);
        }
        // In canonical octet order, M and X are the low bits of the first octet.
        if (! str_contains('048C', $value[1]) || $value === '000000000000') {
            throw InvalidEui48Exception::invalidComponent($value);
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
        } catch (InvalidEui48Exception) {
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
        } catch (InvalidEui48Exception $exception) {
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
        // RFC 9542, section 2.1.3 reserves this entire block for documentation.
        return new static(sprintf('00005E0053%02X', Fake::rng($seed)->nextInt(0, 255)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('EUI-48 has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] Eui48Format $format = Eui48Format::Raw): string
    {
        return match ($format) {
            Eui48Format::Raw => $this->value(),
            Eui48Format::Masked => Mask::window($this->value()),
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
