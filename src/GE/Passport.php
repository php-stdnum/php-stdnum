<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GE;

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
 * Georgian passport numbers in the qualified historical and current lexical envelope only.
 * [CORROBORATED:ge-passport-lexical-envelope] SDA 1068 and PRADO 2005 separately describe NNAANNNNN; exact uppercase ASCII representation.
 * [UNSOURCED:ge-passport-allocation-history] Current allocation restrictions are not globally applied to indistinguishable historical shapes; the final 666 exclusion is ambiguous.
 * FORMAT_ONLY: no issuance, identity, authenticity, status or travel-eligibility claim.
 * Sources, rules and limitations: docs/reference/ge.md#ge-passport-provenance.
 *
 * @link https://sda.gov.ge/wp-content/uploads/2024/11/1068.pdf SDA Order 1068 Annex 1 Article 8, amended ordinary effect 6 October 2025
 * @link https://www.consilium.europa.eu/prado/en/GEO-AO-02001/index.html Historical 2005 ordinary numbering composition
 */
#[NumberType(iso: Iso::GE, kind: Kind::Document, name: 'Georgian passport number (qualified historical and current lexical envelope)', abbreviation: 'Passport', additionalKinds: [Kind::Person], id: 'ge.passport')]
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
        if (preg_match('/\A[0-9]{2}[A-Z]{2}[0-9]{5}\z/D', $value) !== 1) {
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
        $value = '25AA'.$rng->nextInt(1, 5);
        for ($position = 0; $position < 4; $position++) {
            $value .= $rng->nextInt(0, 5);
        }

        return new static($value);
    }

    /** Explicit sensitive disclosure, without a document-class or status inference. */
    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Georgian passport number has no canonical text.');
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
