<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PE;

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
 * Peruvian ordinary electronic passport numbers in the domestic nine-digit family.
 * [CORROBORATED:pe-passport-electronic-positions] An examination describes all nine decimals and the official guide shows the assigned field.
 * [UNSOURCED:pe-passport-allocation-history] Historical forms, overseas series and allocation remain unresolved.
 * FORMAT_ONLY. See docs/reference/pe.md#pe-passport-provenance.
 *
 * @link https://securedocumentnews.com/news/2024/jun/28/the-evolution-of-latam-passports-tradition-meets-innovation-part-3/
 */
#[NumberType(iso: Iso::PE, kind: Kind::Document, name: 'Peruvian ordinary electronic passport number (domestic nine-digit family)', abbreviation: 'Passport', additionalKinds: [Kind::Person], id: 'pe.passport')]
final readonly class Passport implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = PassportFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPassportException::inputTooLarge($value);
        }
        if (preg_match('/\A[A-Z0-9]+\z/D', $value) !== 1) {
            throw InvalidPassportException::invalidFormat($value);
        }
        if (strlen($value) !== 9) {
            throw InvalidPassportException::invalidLength($value);
        }
        if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            throw InvalidPassportException::invalidFormat($value);
        }
        $this->number = new SensitiveParameterValue($value);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidPassportException) {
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
        } catch (InvalidPassportException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Format only; ICAO controls are separate. */
    public static function corroboration(): array
    {
        return [];
    }

    /** Synthetic qualified lexical subset; no allocation or control guarantee. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $value = '12';
        for ($i = 0; $i < 7; $i++) {
            $value .= (string) $rng->nextInt(0, 9);
        }

        return new static($value);
    }

    /** Explicit sensitive disclosure, without a document-class or status inference. */
    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Peruvian passport number has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] PassportFormat $format = PassportFormat::Raw): string
    {
        return match ($format) {
            PassportFormat::Raw => $this->value(),
            PassportFormat::Masked => Mask::window($this->value()),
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
