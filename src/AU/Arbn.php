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
 * Australian Registered Body Number: ASIC's nine-digit registered-body identifier.
 *
 * ASIC explicitly attaches the ACN control formula to ARBN construction. Sharing
 * that mechanism does not identify the register: ACN and ARBN remain distinct
 * classes and stable IDs with overlapping structural domains. Whitespace is
 * stripped; no registration, holder classification or status is inferred.
 *
 * Rules, sources, Faker and neighbours: docs/reference/au.md#au-arbn-provenance.
 *
 * @link https://download.asic.gov.au/media/ftefncyp/messspec.pdf ASIC Datastream Messages Specification v2.80, Appendix B (page 144)
 * @link https://www.asic.gov.au/glossary/australian-registered-body-number-arbn ASIC — ARBN identity
 */
#[NumberType(
    iso: Iso::AU,
    kind: Kind::Company,
    name: 'Australian Registered Body Number',
    abbreviation: 'ARBN',
    id: 'au.arbn',
)]
final readonly class Arbn implements Detectable, Formattable, Fakeable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = ArbnFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidArbnException::inputTooLarge($value);
            }

            $normalized = NumberInput::compact($value);
            if (! ctype_digit($normalized)) {
                throw InvalidArbnException::invalidFormat($normalized);
            }

            if (strlen($normalized) !== 9) {
                throw InvalidArbnException::invalidLength($normalized);
            }

            if (AsicChecksum::digit($normalized) !== (int) $normalized[8]) {
                throw InvalidArbnException::invalidChecksum($normalized);
            }

            $this->value = $normalized;
        } catch (InvalidArbnException $e) {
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
        } catch (InvalidArbnException) {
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
        } catch (InvalidArbnException $e) {
            return $e->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Generate a structural ARBN; allocation/status are unknown and now is ignored. */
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

    public function format(ArbnFormat $format = ArbnFormat::Raw): string
    {
        return match ($format) {
            ArbnFormat::Raw => $this->value,
            ArbnFormat::Masked => Mask::window($this->value, 1, 7),
            ArbnFormat::Separated => substr($this->value, 0, 3).' '.substr($this->value, 3, 3).' '.substr($this->value, 6, 3),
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
