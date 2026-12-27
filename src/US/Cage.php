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
 * US Commercial and Government Entity code.
 *
 * @see https://quicksearch.dla.mil/qsDocDetails.aspx?ident_number=35521
 * @see docs/reference/us.md#us-cage-provenance
 */
#[NumberType(iso: Iso::US, kind: Kind::Company, name: 'US Commercial and Government Entity code', abbreviation: 'CAGE', additionalKinds: [Kind::Person], id: 'us.cage')]
final readonly class Cage implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = CageFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidCageException::inputTooLarge($value);
        }
        $canonical = strtoupper($value);
        if (preg_match('/\A[0-9A-HJ-NP-Z]+\z/D', $canonical) !== 1) {
            throw InvalidCageException::invalidFormat($value);
        }
        if (strlen($value) !== 5) {
            throw InvalidCageException::invalidLength($value);
        }

        if (! ctype_digit($canonical[0]) || ! ctype_digit($canonical[4])) {
            throw InvalidCageException::invalidFormat($value);
        }

        $this->number = new SensitiveParameterValue($canonical);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidCageException) {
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
        } catch (InvalidCageException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** Domestic CAGE spelling in MIL-STD-130N, Change 1, section 3. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);
        $middle = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ';

        return new static(sprintf(
            '%d%s%s%s%d',
            $rng->nextInt(0, 9),
            $middle[$rng->nextInt(0, 33)],
            $middle[$rng->nextInt(0, 33)],
            $middle[$rng->nextInt(0, 33)],
            $rng->nextInt(0, 9),
        ));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('CAGE has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] CageFormat $format = CageFormat::Raw): string
    {
        return match ($format) {
            CageFormat::Raw => $this->value(),
            CageFormat::Masked => Mask::window($this->value()),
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
