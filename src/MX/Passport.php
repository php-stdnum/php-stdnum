<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MX;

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
 * Mexican ordinary passport numbers in qualified modern and historical lexical envelopes.
 * [CORROBORATED:mx-passport-modern-lexical-envelope] One uppercase ASCII letter plus eight decimals; Canadian Embassy ordinary-passport receiving guide.
 * [CORROBORATED:mx-passport-historical-numeric-envelope] Eleven decimal passport numbers on historical E/F/early-G books; Texas DMV 2018 pp. 120/123/124 distinguishes booklet and MRZ fields.
 * [UNSOURCED:mx-passport-allocation-history] Complete allocations, exact overlap dates, shorter letter series and exhaustive current/historical generations remain unqualified.
 * FORMAT_ONLY: no issuance, identity, authenticity, status or travel-eligibility claim.
 * Sources, rules and limitations: docs/reference/mx.md#mx-passport-provenance.
 *
 * @link https://sidof.segob.gob.mx/notas/docFuente/5630645 SRE 2021 distinguishes assigned passport number from the N-series booklet serial
 * @link https://canadaenmexico.com/2024/03/guia-para-tramitar-eta/ Ordinary passport number receiving specification
 * @link https://www.txdmv.gov/sites/default/files/body-files/FDR_Level_I_Job_Aid_2018.pdf Historical passport-number representation
 */
#[NumberType(iso: Iso::MX, kind: Kind::Document, name: 'Mexican passport number (qualified modern and historical lexical representations)', abbreviation: 'Passport', additionalKinds: [Kind::Person], id: 'mx.passport')]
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
        if (strlen($value) !== 9 && strlen($value) !== 11) {
            throw InvalidPassportException::invalidLength($value);
        }
        if (preg_match('/\A(?:[A-Z][0-9]{8}|[0-9]{11})\z/D', $value) !== 1) {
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
        $value = 'G';
        for ($i = 0; $i < 8; $i++) {
            $value .= (string) $rng->nextInt(0, 9);
        }

        return new static($value);
    }

    /** Explicit sensitive disclosure, without a document-class or status inference. */
    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Mexican passport number has no canonical text.');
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
