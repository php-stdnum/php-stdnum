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
use Stdnum\Global\Internal\GtinChecksum;
use Stdnum\Global\Internal\IsmnFaker;
use Stdnum\Global\Internal\IsmnStructure;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * One notated-music identifier: current 9790 or historical M, with the same MOD10 control.
 * [UNSOURCED:global-ismn-allocation-unchecked] structural acceptance without
 * registrant allocation, publication identity/status or rights verification.
 * Rules and limitations: docs/reference/publications-and-products.md#global-ismn-provenance.
 *
 * @link https://ismn-international.org/web_ismn_users_manual_2016/ Fifth revised edition 2016, sections 2/7/10
 * @link https://ismn-international.org/ismn/ranges/ Structural registrant/item boundaries
 * @link https://loc.gov/ismn/structure.html Current and archival ISMN
 */
#[GlobalNumberType(kind: Kind::Product, name: 'International Standard Music Number', abbreviation: 'ISMN', id: 'global.ismn')]
final readonly class Ismn implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = IsmnFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidIsmnException::inputTooLarge($value);
            }
            $normalized = IsmnStructure::normalize($value);
            if (! str_starts_with($normalized, '9790')) {
                throw InvalidIsmnException::invalidComponent($normalized);
            }
            if (! GtinChecksum::isValid($normalized)) {
                throw InvalidIsmnException::invalidChecksum($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidIsmnException $exception) {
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
        } catch (InvalidIsmnException) {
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
        } catch (InvalidIsmnException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Structural control only, never allocation or publication status. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Fixed 97903, seven decimal draws and GS1 control; now is ignored. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(IsmnFaker::build(Fake::rng($seed)));
    }

    /** Identical digits and control, without asserting a GS1 assigned product record. */
    public function toGtin13(): Gtin13
    {
        return new Gtin13($this->value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] IsmnFormat $format = IsmnFormat::Raw): string
    {
        return match ($format) {
            IsmnFormat::Raw => $this->value,
            IsmnFormat::Masked => Mask::window($this->value, 1, 11),
            IsmnFormat::Legacy => 'M'.substr($this->value, 4),
            IsmnFormat::Separated => '979-0-'.substr($this->value, 4, IsmnStructure::registrantLength($this->value))
                .'-'.substr($this->value, 4 + IsmnStructure::registrantLength($this->value), 8 - IsmnStructure::registrantLength($this->value))
                .'-'.$this->value[12],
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
