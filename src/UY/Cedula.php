<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\UY;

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

/** Uruguayan civil identification number (docs/reference/uy.md#uy-cedula-provenance). */
#[NumberType(iso: Iso::UY, kind: Kind::Person, name: 'Uruguayan civil identification number', localName: 'Cédula de Identidad', abbreviation: 'CI', additionalKinds: [Kind::Tax], id: 'uy.cedula')]
final readonly class Cedula implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = CedulaFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidCedulaException::inputTooLarge($value);
        }
        if (ctype_digit($value)) {
            $number = $value;
        } elseif (preg_match('/\A(?:[0-9]{6,7}|(?:[0-9]\.)?[0-9]{3}\.[0-9]{3})-[0-9]\z/D', $value) === 1) {
            $number = str_replace(['.', '-'], '', $value);
        } else {
            throw InvalidCedulaException::invalidFormat($value);
        }
        if (! in_array(strlen($number), [7, 8], true)) {
            throw InvalidCedulaException::invalidLength($value);
        }
        $body = substr($number, 0, -1);
        if ((int) $body === 0) {
            throw InvalidCedulaException::invalidComponent($value);
        }
        if ((self::weightedSum($body) + (int) substr($number, -1)) % 10 !== 0) {
            throw InvalidCedulaException::invalidChecksum($value);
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
        } catch (InvalidCedulaException) {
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
        } catch (InvalidCedulaException $exception) {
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
        $body = (string) Fake::rng($seed)->nextInt(1_000_000, 9_999_999);

        return new static($body.((10 - self::weightedSum($body) % 10) % 10));
    }

    private static function weightedSum(#[\SensitiveParameter] string $body): int
    {
        // Right-align the six-digit historical series under the seven weights.
        return Weighted::sum(str_pad($body, 7, '0', STR_PAD_LEFT), [2, 9, 8, 7, 6, 3, 4]);
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Cedula has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] CedulaFormat $format = CedulaFormat::Raw): string
    {
        return match ($format) {
            CedulaFormat::Raw => $this->value(),
            CedulaFormat::Masked => Mask::window($this->value()),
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
