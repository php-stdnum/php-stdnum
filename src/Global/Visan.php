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
use Stdnum\Global\Internal\IsanChecksum;
use Stdnum\Global\Internal\IsanStructure;
use Stdnum\Global\Internal\VisanFaker;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * V-ISAN checked text; local structure never proves work/version registration.
 * [UNSOURCED:global-visan-allocation-unchecked] arithmetic accepts unknown allocations.
 * Sources, rules and limitations: docs/reference/publications-and-products.md#global-visan-provenance.
 *
 * @link https://committee.iso.org/standard/83124.html Current ISO 2023 identity and structure
 * @link https://isan.org/docs/isan_check_digit_calculation_v2.0.pdf Agency v2.0, 23 February 2007, pp. 4–7: MOD 37,36
 * @link https://www.isan.org/docs/isan_user_guide.pdf User Guide v2.4, 5 September 2016, sections 2.1–2.2
 */
#[GlobalNumberType(kind: Kind::AudiovisualWork, name: 'International Standard Audiovisual Number version identifier', abbreviation: 'V-ISAN', id: 'global.visan')]
final readonly class Visan implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = VisanFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidVisanException::inputTooLarge($value);
            }
            $normalized = IsanStructure::normalize($value, true);
            if (! IsanChecksum::isValid($normalized, true)) {
                throw InvalidVisanException::invalidChecksum($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidVisanException $exception) {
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
        } catch (InvalidVisanException) {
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
        } catch (InvalidVisanException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Arithmetic only; never allocation or work/version existence. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Synthetic local arithmetic only; no assignment or uniqueness guarantee. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(VisanFaker::build(Fake::rng($seed)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function getRoot(): string
    {
        return substr($this->value, 0, 12);
    }

    public function getEpisode(): string
    {
        return substr($this->value, 12, 4);
    }

    public function getIsan(): Isan
    {
        return new Isan(substr($this->value, 0, 17));
    }

    public function getVersion(): string
    {
        return substr($this->value, 17, 8);
    }

    /** Local numerical class; private versions are treated as no version externally. */
    public function getVersionKind(): VisanVersionKind
    {
        if ($this->getVersion() === '00000000') {
            return VisanVersionKind::None;
        }

        return $this->value[17] === 'F' ? VisanVersionKind::Private : VisanVersionKind::Public;
    }

    public function format(#[\SensitiveParameter] VisanFormat $format = VisanFormat::Raw): string
    {
        return match ($format) {
            VisanFormat::Raw => $this->value,
            VisanFormat::Masked => Mask::window($this->value, 1, 24),
            VisanFormat::Separated => implode('-', str_split(substr($this->value, 0, 16), 4)).'-'.$this->value[16].'-'.substr($this->value, 17, 4).'-'.substr($this->value, 21, 4).'-'.$this->value[25],
            VisanFormat::Printed => 'ISAN '.$this->format(VisanFormat::Separated),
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
