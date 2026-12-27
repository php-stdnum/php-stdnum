<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CO;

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

/** Colombian tax identification number (docs/reference/co.md#co-nit-provenance). */
#[NumberType(iso: Iso::CO, kind: Kind::Tax, name: 'Colombian tax identification number', localName: 'Número de Identificación Tributaria', abbreviation: 'NIT', additionalKinds: [Kind::Person, Kind::Company], id: 'co.nit')]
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
        if (preg_match('/\A([0-9]+|[0-9]{1,3}(?:\.[0-9]{3})+)(?:-([0-9]))?\z/D', $value, $fields) !== 1) {
            throw InvalidNitException::invalidFormat($value);
        }
        $body = str_replace('.', '', $fields[1]);
        if (strlen($body) > 13) {
            throw InvalidNitException::invalidLength($value);
        }
        if (isset($fields[2]) && (int) $fields[2] !== self::verifier($body)) {
            throw InvalidNitException::invalidChecksum($value);
        }
        $this->number = new SensitiveParameterValue($body);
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

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $body = (string) Fake::rng($seed)->nextInt(800_000_000, 899_999_999);

        return new static($body.'-'.self::verifier($body));
    }

    private static function verifier(#[\SensitiveParameter] string $body): int
    {
        $weights = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59];
        $remainder = Weighted::sum(strrev($body), array_slice($weights, 0, strlen($body))) % 11;

        return $remainder < 2 ? $remainder : 11 - $remainder;
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('NIT number has no canonical text.');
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
