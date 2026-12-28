<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\CH\Internal\AhvCheckDigit;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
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
 * Swiss thirteen-digit AHV/AVS number: fixed country prefix 756, nine random
 * digits and an EAN-13 check digit. No demographic information is encoded.
 * Dots and whitespace are stripped; presentation is 756.####.####.##.
 *
 * Validator only: the BSV's own-number policy and issuer test-data guidance
 * remain a generation prerequisite. The historical eleven-digit AHV number is
 * a separate coverage gap; inactive/annulled status is outside offline checks.
 * No public personal-existence oracle is used or available to this validator.
 * Enterprise UID is the separate CH\Uid type; VAT and administrative references
 * remain separate coverage gaps and are never accepted as AHV numbers.
 *
 * Rules, sources and grades: docs/reference/ch.md#ch-ahv-provenance
 *
 * @link https://www.zas.admin.ch/de/ahv-nummer-identifikator ZAS — AHV-Nummer, published 2026-03-05
 * @link https://sozialversicherungen.admin.ch/de/d/6938/download BSV WL VA/IK, status 2025-10-01, Rz 1201-1203 and Annex 7
 */
#[NumberType(
    iso: Iso::CH,
    kind: Kind::Person,
    name: 'AHV number',
    localName: 'AHV-Nummer / numéro AVS',
    abbreviation: 'AHVN13',
    id: 'ch.ahv',
)]
final readonly class Ahv implements Detectable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = AhvFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidAhvException::inputTooLarge($value);
            }

            $normalized = preg_replace('/[\s.]+/', '', $value) ?? $value;

            if (! ctype_digit($normalized)) {
                throw InvalidAhvException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 13) {
                throw InvalidAhvException::invalidLength($normalized);
            }
            if (! str_starts_with($normalized, '756')) {
                throw InvalidAhvException::invalidComponent($normalized);
            }
            if (AhvCheckDigit::calculate(substr($normalized, 0, 12)) !== (int) $normalized[12]) {
                throw InvalidAhvException::invalidChecksum($normalized);
            }

            $this->value = $normalized;
        } catch (InvalidAhvException $e) {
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
        } catch (InvalidAhvException) {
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
        } catch (InvalidAhvException $e) {
            return $e->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(AhvFormat $format = AhvFormat::Raw): string
    {
        return match ($format) {
            AhvFormat::Raw => $this->value,
            AhvFormat::Masked => Mask::window($this->value),
            AhvFormat::Separated => substr($this->value, 0, 3).'.'.substr($this->value, 3, 4).'.'.substr($this->value, 7, 4).'.'.substr($this->value, 11, 2),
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

    /** @return array<never, never> */
    public function __debugInfo(): array
    {
        return [];
    }
}
