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
 * Validates only the CRA TTN nine-digit FORMAT and its 01 or 03 prefix.
 * Checksum, assignment and existence are not verified.
 * Present administrative status is not verified.
 *
 * Accepts compact ASCII digits and bounded outer SP/HT/LF/CR/VT/FF only.
 * Every zero is significant. There is no internal grouping, padding, SIN Luhn,
 * serial restriction or authority call. Generation is LEXICAL_ONLY;
 * unknown issuer suffix/control rules remain unverified. The Person/Tax facets describe
 * identifier purpose, not verified identity, residence, eligibility or expiry.
 * Each 20,000,000-string lexical domain can include unallocated numbers or
 * values that fail unknown issuer formation. No issued-number claim is made.
 * [UNSOURCED:ca-ttn-formation] Suffix/control formation is unqualified.
 *
 * Rules, sources and limitations: docs/reference/ca.md#ca-ttn-provenance
 *
 * @link https://www.canada.ca/en/services/taxes/income-tax/personal-income-tax/how-file/tax-software/send-return/netfile.html CRA NETFILE names the TTN and its continuing 01/03 prefix
 * @link https://www.canada.ca/en/revenue-agency/services/e-services/digital-services-businesses/business-account/help-page-download-rejected-tfsa-individual-records.html CRA TFSA errors distinguish ITN/TTN from SIN
 * @link https://www.canada.ca/en/revenue-agency/services/tax/individuals/educational-programs/starting-work.html CRA identifies individuals' distinct ITN/TTN tax purposes
 */
#[NumberType(
    iso: Iso::CA,
    kind: Kind::Person,
    name: 'CRA Temporary Tax Number (format only)',
    abbreviation: 'TTN',
    additionalKinds: [Kind::Tax],
    id: 'ca.ttn',
)]
final readonly class Ttn implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = TtnFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidTtnException::inputTooLarge($value);
            }

            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\\A[0-9]+\\z/D', $normalized) !== 1) {
                throw InvalidTtnException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 9) {
                throw InvalidTtnException::invalidLength($normalized);
            }
            if (! in_array(substr($normalized, 0, 2), ['01', '03'], true)) {
                throw InvalidTtnException::invalidComponent($normalized);
            }

            $this->value = $normalized;
        } catch (InvalidTtnException $exception) {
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
        } catch (InvalidTtnException) {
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
        } catch (InvalidTtnException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /**
     * LEXICAL_ONLY: prefix 01/03, then seven padded decimal suffix digits.
     * No SIN Luhn or unknown issuer control is inferred. Values can coincide
     * with issued identifiers; no assignment, reservation, expiry or status claim.
     * now is ignored. The exact limits are in docs/guide/generation.md and
     * docs/development/architecture.md#deterministic-generation-and-time.
     */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static('0'.[1, 3][$rng->nextInt(0, 1)].sprintf('%07d', $rng->nextInt(0, 9_999_999)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] TtnFormat $format = TtnFormat::Raw): string
    {
        return match ($format) {
            TtnFormat::Raw => $this->value,
            TtnFormat::Masked => Mask::window($this->value),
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

    /** @return array<never, never> */
    public function __debugInfo(): array
    {
        return [];
    }
}
