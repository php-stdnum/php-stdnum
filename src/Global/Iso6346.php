<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\GlobalNumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Global\Internal\Iso6346Checksum;
use Stdnum\Global\Internal\Iso6346Faker;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * ISO 6346 container identification: three owner letters, equipment category, six serial digits, control.
 * [CORROBORATED:global-iso6346-checksum] Current Annex A is not fully accessible.
 * [UNSOURCED:global-iso6346-allocation-unchecked] Registration and assignment are unchecked.
 * Sources, rules and limitations: docs/reference/international.md#global-iso6346-provenance.
 *
 * @link https://www.iso.org/standard/83558.html ISO 6346:2022, corrected August 2022
 * @link https://www.bic-code.org/identification-number/ Formation and category definitions
 * @link https://www.bic-code.org/check-digit-calculator/ Current control corroboration
 */
#[GlobalNumberType(kind: Kind::Object, name: 'ISO 6346 container identification number', abbreviation: 'ISO 6346', id: 'global.iso6346')]
final readonly class Iso6346 implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = Iso6346Format::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidIso6346Exception::inputTooLarge($value);
            }
            // Section 7.2.1.1: joined owner/category, at least one space before
            // the serial, one before the check digit. No case folding or trim.
            $normalized = preg_match('/\A[A-Z]{4} +[0-9]{6} [0-9]\z/D', $value) === 1
                ? str_replace(' ', '', $value)
                : $value;
            if (preg_match('/\A[A-Z0-9]+\z/D', $normalized) !== 1) {
                throw InvalidIso6346Exception::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 11) {
                throw InvalidIso6346Exception::invalidLength($normalized);
            }
            if (preg_match('/\A[A-Z]{3}[UJZ][0-9]{7}\z/D', $normalized) !== 1) {
                throw InvalidIso6346Exception::invalidFormat($normalized);
            }
            if (! Iso6346Checksum::isValid($normalized)) {
                throw InvalidIso6346Exception::invalidChecksum($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidIso6346Exception $exception) {
            throw $exception->forInput($value);
        }
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidIso6346Exception) {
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
        } catch (InvalidIso6346Exception $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local check digit only, never a registered owner or container. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Ten local draws and a control, without allocation, uniqueness or nonassignment guarantees. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(Iso6346Faker::build(Fake::rng($seed)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function getOwnerCode(): string
    {
        return substr($this->value, 0, 3);
    }

    public function getEquipmentCategory(): string
    {
        return $this->value[3];
    }

    public function getSerialNumber(): string
    {
        return substr($this->value, 4, 6);
    }

    public function getCheckDigit(): string
    {
        return $this->value[10];
    }

    public function format(#[\SensitiveParameter] Iso6346Format $format = Iso6346Format::Raw): string
    {
        return match ($format) {
            Iso6346Format::Raw => $this->value,
            Iso6346Format::Masked => Mask::window($this->value),
            Iso6346Format::Separated => substr($this->value, 0, 4).' '.substr($this->value, 4, 6).' '.$this->value[10],
        };
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
