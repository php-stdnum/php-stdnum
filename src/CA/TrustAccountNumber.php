<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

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
 * Checks the Canadian CRA trust account number FORMAT: T plus eight ASCII digits.
 * A successful check does not establish checksum formation, CRA issuance,
 * allocation or current account existence. The administrative missing-number
 * placeholder T00000000 also satisfies this lexical contract.
 *
 * Accepts raw T######## or the printed T##-####-## form, lowercase t, and outer
 * ASCII SP/HT/LF/CR/VT/FF only. All eight numeric digits, including zeros, remain
 * intact. No serial restrictions, semantic extraction or authority call.
 * Generation is LEXICAL_ONLY; unknown serial/control rules remain unverified.
 * Related RC and special non-resident accounts are separate coverage gaps.
 * [UNSOURCED:ca-trust-account-number-formation] Unknown serial/control formation.
 *
 * Rules, sources and limitations: docs/reference/ca.md#ca-trust-account-number-provenance
 *
 * @link https://www.canada.ca/en/revenue-agency/services/tax/trust-administrators/t3-return/enhanced-reporting-rules-trusts-bare-trusts-faq.html CRA enhanced trust reporting FAQ, table 1
 * @link https://www.canada.ca/en/revenue-agency/services/forms-publications/publications/t4013/t3-trust-guide.html CRA T4013, trust account number and boxes 12/14
 * @link https://www.canada.ca/content/dam/cra-arc/formspubs/pbg/t3app/t3app-25e.pdf CRA T3APP E(25), pages 1 and 3
 * @link https://www.canada.ca/en/revenue-agency/services/e-services/filing-information-returns-electronically-t4-t5-other-types-returns-overview/t619/t1061.html CRA T1061 2023V1, TrustInformation/TrustAccountNumber
 * @link https://www.canada.ca/en/revenue-agency/services/tax/businesses/topics/payroll/completing-filing-information-returns/t4a-rca-summary.html CRA corresponding custodian trust account number
 */
#[NumberType(
    iso: Iso::CA,
    kind: Kind::Tax,
    name: 'CRA trust account number (format only)',
    abbreviation: 'TN',
    id: 'ca.trust_account_number',
)]
final readonly class TrustAccountNumber implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = TrustAccountNumberFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidTrustAccountNumberException::inputTooLarge($value);
            }

            $normalized = trim($value, " \t\n\r\v\f");

            if (preg_match('/\A[Tt][0-9]*\z/', $normalized) === 1) {
                if (strlen($normalized) !== 9) {
                    throw InvalidTrustAccountNumberException::invalidLength($normalized);
                }
            } elseif (preg_match('/\A[Tt][0-9]{2}-[0-9]{4}-[0-9]{2}\z/', $normalized) === 1) {
                $normalized = str_replace('-', '', $normalized);
            } else {
                throw InvalidTrustAccountNumberException::invalidFormat($normalized);
            }

            $this->value = 'T'.substr($normalized, 1);
        } catch (InvalidTrustAccountNumberException $e) {
            throw $e->forInput($value);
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
        } catch (InvalidTrustAccountNumberException) {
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
        } catch (InvalidTrustAccountNumberException $e) {
            return $e->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /**
     * LEXICAL_ONLY: one suffix draw 1..99,999,999 padded after T.
     * T00000000 remains parser-positive but is never generated. Unknown serial
     * controls, assignment, reservation, uniqueness and status are unverified.
     * now is ignored. The exact limits are in docs/guide/generation.md and
     * docs/development/architecture.md#deterministic-generation-and-time.
     */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        return new static('T'.sprintf('%08d', Fake::rng($seed)->nextInt(1, 99_999_999)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(TrustAccountNumberFormat $format = TrustAccountNumberFormat::Raw): string
    {
        return match ($format) {
            TrustAccountNumberFormat::Raw => $this->value,
            TrustAccountNumberFormat::Masked => Mask::window($this->value, 1, 7),
            TrustAccountNumberFormat::Separated => substr($this->value, 0, 3).'-'.substr($this->value, 3, 4).'-'.substr($this->value, 7, 2),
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
