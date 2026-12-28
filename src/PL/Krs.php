<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL;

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
 * Polish National Court Register field for registered organisations (docs/reference/pl.md#pl-krs-provenance).
 *
 * @see https://api.sejm.gov.pl/eli/acts/DU/2026/649/text.pdf
 */
#[NumberType(iso: Iso::PL, kind: Kind::Company, name: 'Polish National Court Register number', localName: 'Numer Krajowego Rejestru Sądowego', abbreviation: 'KRS', id: 'pl.krs')]
final readonly class Krs implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = KrsFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidKrsException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidKrsException::invalidFormat($value);
        }
        if (strlen($value) !== 10) {
            throw InvalidKrsException::invalidLength($value);
        }
        $this->value = $value;
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidKrsException) {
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
        } catch (InvalidKrsException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** Ten decimal KRS positions in two independently sampled five-digit blocks. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static(sprintf('%05d%05d', $rng->nextInt(0, 99_999), $rng->nextInt(0, 99_999)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] KrsFormat $format = KrsFormat::Raw): string
    {
        return match ($format) {
            KrsFormat::Raw => $this->value,
            KrsFormat::Masked => Mask::window($this->value),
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
