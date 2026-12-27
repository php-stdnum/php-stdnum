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
use Stdnum\Global\Internal\IsniChecksum;
use Stdnum\Global\Internal\IsniFaker;
use Stdnum\Global\Internal\IsniStructure;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Opaque public-identity structure and ISO/IEC 7064 MOD 11-2 control.
 * [UNSOURCED:global-isni-allocation-unchecked] structural acceptance proves no
 * allocation, holder classification, identity existence, relationship or status.
 * Sources, rules and limitations: docs/reference/publications-and-products.md#global-isni-provenance.
 *
 * @link https://www.iso.org/standard/87177.html ISO 27729:2024 edition 2, November 2024
 * @link https://cdn.standards.iteh.ai/samples/87177/3bea4cd1719644159883964978cc57fa/ISO-27729-2024.pdf Public section 4 and complete Annexes A/B
 * @link https://isni.bowker.com/faqs Public identities and separate registration operations
 */
#[GlobalNumberType(kind: Kind::PublicIdentity, name: 'International Standard Name Identifier', abbreviation: 'ISNI', id: 'global.isni')]
final readonly class Isni implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = IsniFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidIsniException::inputTooLarge($value);
            }
            $normalized = IsniStructure::normalize($value);
            if (! IsniChecksum::isValid($normalized)) {
                throw InvalidIsniException::invalidChecksum($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidIsniException $exception) {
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
        } catch (InvalidIsniException) {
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
        } catch (InvalidIsniException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Arithmetic only; never allocation or holder identity. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Fifteen decimal draws plus control; local test construction, never assignment. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(IsniFaker::build(Fake::rng($seed)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] IsniFormat $format = IsniFormat::Raw): string
    {
        return match ($format) {
            IsniFormat::Raw => $this->value,
            IsniFormat::Masked => Mask::window($this->value, 1, 14),
            IsniFormat::Separated => substr($this->value, 0, 4).' '.substr($this->value, 4, 4).' '.substr($this->value, 8, 4).' '.substr($this->value, 12, 4),
            IsniFormat::Printed => 'ISNI '.$this->format(IsniFormat::Separated),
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
