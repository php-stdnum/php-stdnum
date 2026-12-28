<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Algorithm\Iso7064Mod97_10;
use Stdnum\Attribute\GlobalNumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Global\Internal\RfCreditorReferenceFaker;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * ISO 11649:2009 RF Creditor Reference, retaining reference case and zeros.
 * Local syntax and control only; no invoice, payment or assignment lookup.
 * Sources, rules and limitations: docs/reference/banking-and-securities.md#global-rf-creditor-reference-provenance.
 *
 * @link https://www.iso.org/standard/50649.html Edition 1, confirmed 2025
 * @link https://www.europeanpaymentscouncil.eu/document-library/implementation-guidelines/sepa-credit-transfer-customer-psp-implementation-1 Structured remittance information
 */
#[GlobalNumberType(kind: Kind::Bank, name: 'RF Creditor Reference', abbreviation: 'RF', id: 'global.rf_creditor_reference')]
final readonly class RfCreditorReference implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = RfCreditorReferenceFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidRfCreditorReferenceException::inputTooLarge($value);
            }
            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\A(?:[A-Za-z0-9]+|(?:[A-Za-z0-9]{4} )+[A-Za-z0-9]{1,4})\z/D', $normalized) !== 1 || ! str_starts_with($normalized, 'RF')) {
                throw InvalidRfCreditorReferenceException::invalidFormat($normalized);
            }
            $normalized = str_replace(' ', '', $normalized);
            if (strlen($normalized) < 5 || strlen($normalized) > 25) {
                throw InvalidRfCreditorReferenceException::invalidLength($normalized);
            }
            if (preg_match('/\ARF[0-9]{2}[A-Za-z0-9]+\z/D', $normalized) !== 1) {
                throw InvalidRfCreditorReferenceException::invalidFormat($normalized);
            }
            // Clause 6.2 verifies remainder one. The 02..98 generation interval
            // is not an additional rejection rule. Letter case is equivalent
            // for arithmetic, but remains significant reference text.
            if (! Iso7064Mod97_10::isValid(substr($normalized, 4).substr($normalized, 0, 4))) {
                throw InvalidRfCreditorReferenceException::invalidChecksum($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidRfCreditorReferenceException $exception) {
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
        } catch (InvalidRfCreditorReferenceException) {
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
        } catch (InvalidRfCreditorReferenceException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local control evidence, without creditor or invoice attribution. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Synthetic local structure and control only; now is ignored without inspection. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(RfCreditorReferenceFaker::build(Fake::rng($seed)));
    }

    public function getReference(): string
    {
        return substr($this->value, 4);
    }

    public function getCheckDigits(): string
    {
        return substr($this->value, 2, 2);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] RfCreditorReferenceFormat $format = RfCreditorReferenceFormat::Raw): string
    {
        return match ($format) {
            RfCreditorReferenceFormat::Raw => $this->value,
            RfCreditorReferenceFormat::Masked => Mask::window($this->value),
            RfCreditorReferenceFormat::Separated => implode(' ', str_split($this->value, 4)),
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
