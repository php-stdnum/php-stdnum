<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FI;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Pre-18 September 2019 association register serial (docs/reference/fi.md#fi-associationid-provenance).
 *
 * [CORROBORATED:fi-associationid-historical-width] Historical register serials occupy up to six digits.
 */
#[NumberType(iso: Iso::FI, kind: Kind::Company, name: 'Historical Finnish Register of Associations registration number', id: 'fi.associationid')]
final readonly class AssociationId implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = AssociationIdFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidAssociationIdException::inputTooLarge($value);
        }
        $digits = $value;
        if (preg_match('/\A[0-9]{1,3}\.[0-9]{3}\z/D', $value) === 1) {
            $digits = str_replace('.', '', $value);
        }
        if (! ctype_digit($digits)) {
            throw InvalidAssociationIdException::invalidFormat($value);
        }
        if (strlen($digits) > 6) {
            throw InvalidAssociationIdException::invalidLength($value);
        }
        $serial = ltrim($digits, '0');
        if ($serial === '') {
            throw InvalidAssociationIdException::invalidComponent($value);
        }
        $this->value = $serial;
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidAssociationIdException) {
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
        } catch (InvalidAssociationIdException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static((string) Fake::rng($seed)->nextInt(1, 999_999));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] AssociationIdFormat $format = AssociationIdFormat::Raw): string
    {
        return match ($format) {
            AssociationIdFormat::Raw => $this->value,
            AssociationIdFormat::Grouped => strlen($this->value) > 3
                ? substr($this->value, 0, -3).'.'.substr($this->value, -3)
                : $this->value,
            AssociationIdFormat::Masked => Mask::window($this->value),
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
