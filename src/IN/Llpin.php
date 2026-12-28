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
 * Indian Limited Liability Partnership Identification Number.
 *
 * [CORROBORATED:in-llpin-scope] Certificate positions in the RBI reporting profile.
 *
 * @see https://www.mca.gov.in/content/mca/global/en/mca/fo-llp-services/find-llpin.html
 * @see docs/reference/in.md#in-llpin-provenance
 */
#[NumberType(iso: Iso::IN, kind: Kind::Company, name: 'Indian Limited Liability Partnership Identification Number', abbreviation: 'LLPIN', id: 'in.llpin')]
final readonly class Llpin implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = LlpinFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidLlpinException::inputTooLarge($value);
        }
        $canonical = strtoupper($value);
        if (preg_match('/\A[0-9A-Z-]+\z/D', trim($canonical, '-')) !== 1) {
            throw InvalidLlpinException::invalidFormat($value);
        }
        if (! in_array(strlen($value), [7, 8], true)) {
            throw InvalidLlpinException::invalidLength($value);
        }

        if (preg_match('/\A[A-Z]{3}-?[0-9]{4}\z/D', $canonical) !== 1) {
            throw InvalidLlpinException::invalidFormat($value);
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
        } catch (InvalidLlpinException) {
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
        } catch (InvalidLlpinException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** Domestic certificate spelling, independently documented in in.llpin. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static(sprintf(
            '%c%c%c%04d',
            $rng->nextInt(ord('A'), ord('Z')),
            $rng->nextInt(ord('A'), ord('Z')),
            $rng->nextInt(ord('A'), ord('Z')),
            $rng->nextInt(0, 9999),
        ));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('LLPIN has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] LlpinFormat $format = LlpinFormat::Raw): string
    {
        return match ($format) {
            LlpinFormat::Raw => $this->value(),
            LlpinFormat::Separated => substr($this->value(), 0, 3).'-'.substr($this->value(), 3),
            LlpinFormat::Masked => Mask::window($this->value()),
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
