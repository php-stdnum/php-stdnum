<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GN;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Algorithm\Luhn;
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
 * Guinean permanent tax identification number (docs/reference/gn.md#gn-nifp-provenance).
 *
 * @see https://dgi.gov.gn/
 */
#[NumberType(iso: Iso::GN, kind: Kind::Tax, name: 'Guinean permanent tax identification number', localName: 'Numéro d’identification fiscale permanent', abbreviation: 'NIFp', additionalKinds: [Kind::Company, Kind::Person], id: 'gn.nifp')]
final readonly class Nifp implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NifpFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidNifpException::inputTooLarge($value);
        }
        if (ctype_digit($value)) {
            if (strlen($value) !== 9) {
                throw InvalidNifpException::invalidLength($value);
            }
            $digits = $value;
        } else {
            if (preg_match('/\A[0-9]{3}-[0-9]{3}-[0-9]{3}\z/D', $value) !== 1) {
                throw InvalidNifpException::invalidFormat($value);
            }
            $digits = str_replace('-', '', $value);
        }
        if (! Luhn::isValid($digits)) {
            throw InvalidNifpException::invalidChecksum($value);
        }
        $this->number = new SensitiveParameterValue($digits);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidNifpException) {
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
        } catch (InvalidNifpException $exception) {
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
        $body = (string) Fake::rng($seed)->nextInt(10_000_000, 99_999_999);

        return new static($body.Luhn::checkDigit($body));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('NIFp has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] NifpFormat $format = NifpFormat::Raw): string
    {
        return match ($format) {
            NifpFormat::Raw => $this->value(),
            NifpFormat::Masked => Mask::window($this->value()),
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
