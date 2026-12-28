<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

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
 * CMS production Medicare beneficiary field (docs/reference/us.md#us-mbi-provenance).
 * [UNSOURCED:us-mbi-issuance-filter] The issuer's inappropriate-sequence list is unavailable.
 */
#[NumberType(iso: Iso::US, kind: Kind::Person, name: 'Medicare Beneficiary Identifier', abbreviation: 'MBI', id: 'us.mbi')]
final readonly class Mbi implements Detectable, Fakeable, Formattable, SensitiveIdentifier, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = MbiFormat::class;

    /** CMS sample card and fictional SSNRI presentation specimen, respectively. */
    private const EXAMPLES = ['1EG4TE5MK72', '1EG4TE5MK73'];

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidMbiException::inputTooLarge($value);
        }
        $value = strtoupper($value);
        if (str_contains($value, '-')) {
            if (preg_match('/\A[A-Z0-9]{4}-[A-Z0-9]{3}-[A-Z0-9]{4}\z/D', $value) !== 1) {
                throw InvalidMbiException::invalidFormat($value);
            }
            $value = str_replace('-', '', $value);
        }
        if (preg_match('/\A[0-9ACDEFGHJKMNPQRTUVWXY]+\z/D', $value) !== 1) {
            throw InvalidMbiException::invalidFormat($value);
        }
        if (strlen($value) !== 11) {
            throw InvalidMbiException::invalidLength($value);
        }
        if (preg_match('/\A[1-9][A-Z][A-Z0-9][0-9][A-Z][A-Z0-9][0-9][A-Z]{2}[0-9]{2}\z/D', $value) !== 1) {
            throw InvalidMbiException::invalidFormat($value);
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
        } catch (InvalidMbiException) {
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
        } catch (InvalidMbiException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** Selects one of the two exact CMS teaching specimens. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(self::EXAMPLES[Fake::rng($seed)->nextInt(0, 1)]);
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('MBI has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] MbiFormat $format = MbiFormat::Raw): string
    {
        $value = $this->value();

        return match ($format) {
            MbiFormat::Raw => $value,
            MbiFormat::Masked => Mask::window($value),
            MbiFormat::Separated => substr($value, 0, 4).'-'.substr($value, 4, 3).'-'.substr($value, 7),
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
