<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IN;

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

/**
 * Indian Udyam Registration Number issued through the standard Udyam portal.
 *
 * @see https://www.udyamregistration.gov.in/Udyam_Verify.aspx
 * @see docs/reference/in.md#in-udyam-provenance
 */
#[NumberType(iso: Iso::IN, kind: Kind::Company, name: 'Indian Udyam Registration Number (standard Udyam portal)', abbreviation: 'UDYAM', id: 'in.udyam')]
final readonly class Udyam implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = UdyamFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidUdyamException::inputTooLarge($value);
        }
        $canonical = strtoupper($value);
        if (preg_match('/\A[0-9A-Z-]+\z/D', trim($canonical, '-')) !== 1) {
            throw InvalidUdyamException::invalidFormat($value);
        }
        if (! in_array(strlen($value), [16, 19], true)) {
            throw InvalidUdyamException::invalidLength($value);
        }

        if (preg_match('/\AUDYAM(-?)[A-Z]{2}\1[0-9]{2}\1[0-9]{7}\z/D', $canonical) !== 1) {
            throw InvalidUdyamException::invalidFormat($value);
        }

        $this->number = new SensitiveParameterValue(str_replace('-', '', $canonical));
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidUdyamException) {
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
        } catch (InvalidUdyamException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** The standard Ministry portal's UDYAM-XX-00-0000000 profile. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static(sprintf(
            'UDYAM%c%c%02d%07d',
            $rng->nextInt(ord('A'), ord('Z')),
            $rng->nextInt(ord('A'), ord('Z')),
            $rng->nextInt(0, 99),
            $rng->nextInt(0, 9_999_999),
        ));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('UDYAM has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] UdyamFormat $format = UdyamFormat::Raw): string
    {
        return match ($format) {
            UdyamFormat::Raw => $this->value(),
            UdyamFormat::Separated => substr($this->value(), 0, 5).'-'.substr($this->value(), 5, 2).'-'.substr($this->value(), 7, 2).'-'.substr($this->value(), 9),
            UdyamFormat::Masked => Mask::window($this->value()),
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
