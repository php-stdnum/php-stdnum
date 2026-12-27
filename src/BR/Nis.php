<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BR;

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
 * Brazilian social registration number used in the CNIS (docs/reference/br.md#br-nis-provenance).
 *
 * @see docs/reference/br.md#br-nis-provenance
 */
#[NumberType(iso: Iso::BR, kind: Kind::Person, name: 'Brazilian social registration number', localName: 'Número de Identificação Social', abbreviation: 'NIS', id: 'br.nis')]
final readonly class Nis implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NisFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidNisException::inputTooLarge($value);
        }
        if (preg_match('/\A[0-9]{3}\.[0-9]{5}\.[0-9]{2}-[0-9]\z/D', $value) === 1) {
            $value = str_replace(['.', '-'], '', $value);
        }
        if (! ctype_digit($value)) {
            throw InvalidNisException::invalidFormat($value);
        }
        if (strlen($value) !== 11) {
            throw InvalidNisException::invalidLength($value);
        }
        if ($value === '00000000000') {
            throw InvalidNisException::missingRegistration($value);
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
        } catch (InvalidNisException) {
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
        } catch (InvalidNisException $exception) {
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
        $rng = Fake::rng($seed);
        do {
            $body = '106'.sprintf('%07d', $rng->nextInt(0, 9_999_999));
            $remainder = Weighted::sum($body, [3, 2, 9, 8, 7, 6, 5, 4, 3, 2]) % 11;
        } while ($remainder === 1);

        return new static($body.(($remainder === 0) ? 0 : 11 - $remainder));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('NIS has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] NisFormat $format = NisFormat::Raw): string
    {
        return match ($format) {
            NisFormat::Raw => $this->value(),
            NisFormat::Masked => Mask::window($this->value()),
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
