<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\AU\Internal\AsicChecksum;
use Stdnum\AU\Internal\AsicFaker;
use Stdnum\AU\Internal\NumberInput;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Australian Company Number: nine digits with ASIC's modified modulus-10 control.
 *
 * Whitespace is stripped and leading zeros retained. ACN and ARBN share their
 * sourced arithmetic while remaining separate register identities. This value
 * proves structural conformance only, not registration, legal form or status.
 *
 * Rules, sources, Faker and neighbours: docs/reference/au.md#au-acn-provenance.
 *
 * @link https://download.asic.gov.au/media/ftefncyp/messspec.pdf ASIC Datastream Messages Specification v2.80, Appendix B (page 144)
 * @link https://www.asic.gov.au/for-business-and-companies/companies/register-a-company/australian-company-number-acn ASIC — Australian Company Number
 */
#[NumberType(
    iso: Iso::AU,
    kind: Kind::Company,
    name: 'Australian Company Number',
    abbreviation: 'ACN',
    id: 'au.acn',
)]
final readonly class Acn implements Detectable, Formattable, Fakeable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = AcnFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidAcnException::inputTooLarge($value);
            }

            $normalized = NumberInput::compact($value);
            if (! ctype_digit($normalized)) {
                throw InvalidAcnException::invalidFormat($normalized);
            }

            if (strlen($normalized) !== 9) {
                throw InvalidAcnException::invalidLength($normalized);
            }

            if (AsicChecksum::digit($normalized) !== (int) $normalized[8]) {
                throw InvalidAcnException::invalidChecksum($normalized);
            }

            $this->value = $normalized;
        } catch (InvalidAcnException $e) {
            throw $e->forInput($value);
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
        } catch (InvalidAcnException) {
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
        } catch (InvalidAcnException $e) {
            return $e->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Generate a structural ACN; allocation/status are unknown and now is ignored. */
    public static function fake(?int $seed = null, ?DateTimeImmutable $now = null): static
    {
        return new self(AsicFaker::build($seed));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(AcnFormat $format = AcnFormat::Raw): string
    {
        return match ($format) {
            AcnFormat::Raw => $this->value,
            AcnFormat::Masked => Mask::window($this->value, 1, 7),
            AcnFormat::Separated => substr($this->value, 0, 3).' '.substr($this->value, 3, 3).' '.substr($this->value, 6, 3),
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
