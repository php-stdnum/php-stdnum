<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FJ;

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
 * Fijian ordinary passport number. FORMAT_ONLY.
 * [CORROBORATED:fj-passport-decimal-widths] Six or seven digits in the qualified ordinary family.
 * See docs/reference/fj.md#fj-passport-provenance.
 *
 * @link https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf
 */
#[NumberType(iso: Iso::FJ, kind: Kind::Document, name: 'Fijian ordinary passport number (six- and seven-digit families)', abbreviation: 'Passport', additionalKinds: [Kind::Person], id: 'fj.passport')]
final readonly class Passport implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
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
        if (! in_array(strlen($value), [6, 7], true)) {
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

    /** Six-digit ordinary passport number from the documented visual field. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static(sprintf('%06d', $rng->nextInt(0, 999_999)));
    }

    /** Explicit sensitive disclosure, without a document-class or status inference. */
    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Fijian passport number has no canonical text.');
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
