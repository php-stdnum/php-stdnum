<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MT;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\BranchFaceted;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\MT\Internal\IdentityCardFaker;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Maltese identity card number value object — the citizen identifier issued by
 * Identità, which for Maltese nationals **is** their personal Tax Identification
 * Number (TIN).
 *
 * Seven digits followed by one category letter drawn from the fixed set
 * `{A, B, G, H, L, M, P, Z}` (the letter encodes island — Malta vs Gozo — and the
 * century band of registration; `A` marks a foreign resident, `P` a citizen born
 * abroad). There is **no check digit**: the number carries no self-verifying
 * structure, so validation is exactly the format and the enumerated letter — a
 * deliberately shallow, format-only guarantee (empty corroboration, the bottom of
 * the `detect()` ladder). No unsourced strictness is added: the digits are not
 * range-checked, an all-zero body is not forbidden, and the letter is never
 * cross-checked against the digits (no primary source defines such a rule, and
 * enforcing one would risk a false-negative).
 *
 * The official structure `(0000)999L till 9999999L` permits a **short form** with
 * up to four leading zeros omitted, so 3–7 significant digits are accepted and
 * canonicalised by left-padding to seven ({@see compact()}); the letter is
 * upper-cased (matching is case-insensitive). The card number **is** the
 * individual TIN, so it registers under both {@see Kind::Person} and
 * {@see Kind::Tax} (docs/reference/mt.md#mt-identity-card-provenance); it is distinct from the Maltese VAT number
 * ({@see Vat}) and from the separate 9-digit TIN issued to non-nationals.
 *
 * Provenance: the 7-digit + one-of-eight-letters structure, the leading-zero
 * short form and the ID-card = TIN identity are [SOURCED] and agree verbatim
 * across the EU Commission TIN portal and the OECD AEOI sheet for Malta. See
 * mt.identity_card.
 *
 * Also declared, not validated: the social security number of people without a
 * Maltese identity card (`mt-social-security-number`), whose shape is not
 * published.
 *
 * Rules, sources and grades: docs/reference/mt.md#mt-identity-card-provenance
 *
 * @link https://identita.gov.mt/identity-cards-unit/useful-info/ Identità (Malta) — Identity Cards Unit — Useful Info
 * @link https://identita.gov.mt/identity-cards-unit/faqs/ Identità — registration ordinal, year and category meanings
 * @link https://legislation.mt/eli/cap/16/eng/pdf Civil Code, arts 238-241 and 245 — progressive annual birth register
 * @link https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/malta-tin.pdf OECD (jurisdiction-supplied by Malta) — Malta — Information on Tax Identification Numbers
 */
#[NumberType(
    iso: Iso::MT,
    kind: Kind::Person,
    name: 'identity card number',
    localName: 'numru tal-karta tal-identità',
    abbreviation: 'ID',
    additionalKinds: [Kind::Tax],
)]
final readonly class IdentityCard implements BranchFaceted, Detectable, Formattable, Fakeable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = IdentityCardFormat::class;

    /** The eight allowed category letters (Malta/Gozo × century band, plus A/P). */
    private const LETTERS = 'ABGHLMPZ';

    public string $value;

    /** The category letter — `A` marks a foreign resident's residence card. */
    public string $letter;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidIdentityCardException::inputTooLarge($value);
            }

            $normalized = strtoupper(preg_replace('/[\s\-]+/', '', $value) ?? $value);

            // Canonical guard order (docs/development/architecture.md#validation-and-typed-failures): character class before length. The
            // alphabet is digits plus a trailing category letter; empty or anything else
            // is InvalidFormat, a total length outside 4-8 (i.e. 3-7 digits plus one
            // letter) is InvalidLength, and the digits-then-letter shape stays
            // InvalidFormat.
            if ($normalized === '' || preg_match('/[^0-9A-Z]/', $normalized) === 1) {
                throw InvalidIdentityCardException::invalidFormat($normalized);
            }

            // 3–7 significant digits plus one letter: the full form is eight characters,
            // the short form omits up to four leading zeros (official structure
            // `(0000)999L till 9999999L`).
            if (strlen($normalized) < 4 || strlen($normalized) > 8) {
                throw InvalidIdentityCardException::invalidLength($normalized);
            }

            // Shape: one or more digits then exactly one letter. Anything else — no
            // letter, a leading/embedded letter, two letters — is a format error.
            if (! preg_match('/^\d+[A-Z]$/', $normalized)) {
                throw InvalidIdentityCardException::invalidFormat($normalized);
            }

            $digits = substr($normalized, 0, -1);
            $letter = substr($normalized, -1);

            if (! str_contains(self::LETTERS, $letter)) {
                throw InvalidIdentityCardException::invalidComponent($normalized);
            }

            // Canonicalise the short form back to seven digits (spec: IT storage
            // "must always be 8 characters; the first 0 must always be recorded").
            $this->value = str_pad($digits, 7, '0', STR_PAD_LEFT).$letter;
            $this->letter = $letter;
        } catch (InvalidIdentityCardException $e) {
            throw $e->forInput($value);
        }
    }

    /**
     * Branch-level facets (docs/development/architecture.md#registry-and-detection). The card number is a Maltese national's
     * personal TIN, which is why the type carries {@see Kind::Tax} — but Identità
     * says the `A` letter is *"applicable to foreign persons who have received a
     * Residence Permit"*, and the Malta TIN sheet says non-Maltese nationals are
     * issued a **separate nine-digit** taxpayer number. So an `A` card identifies
     * its holder without being their TIN, and reporting it as a Tax match asserts
     * something the authority contradicts.
     *
     * @return list<Kind>
     */
    public function kinds(): array
    {
        return $this->letter === 'A'
            ? [Kind::Person]
            : [Kind::Person, Kind::Tax];
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    /**
     * Construct an ordinary M/L registration number, not a date of birth.
     * Defaults to now's civil registration year; supported years are 1900..1999
     * and 2001..2099, never after now. No allocation or reserved-number promise.
     * See mt.identity_card and docs/guide/generation.md for this narrow generation domain.
     */
    public static function fake(?int $registrationYear = null, ?int $seed = null, ?DateTimeImmutable $now = null): static
    {
        return IdentityCardFaker::build($registrationYear, $seed, $now);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidIdentityCardException) {
            return null;
        }
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return self::tryParse($value) !== null;
    }

    /**
     * Non-throwing reason probe: null when valid, else the failure reason.
     */
    public static function check(#[\SensitiveParameter] string $value): ?InvalidReason
    {
        try {
            new self($value);

            return null;
        } catch (InvalidIdentityCardException $e) {
            return $e->reason;
        }
    }

    /**
     * Corroboration surface: **empty**. The number has no check digit, no
     * embedded verifiable date and no region-table lookup — it is a format-only
     * match, the lowest depth in `detect()` (docs/development/architecture.md#registry-and-detection).
     *
     * @return list<Corroboration>
     */
    public static function corroboration(): array
    {
        return [];
    }

    public function value(): string
    {
        return $this->value;
    }

    /**
     * Canonical form: seven digits (short form left-padded with zeros) plus the
     * upper-cased letter (decision canonicalization — canonicalisation, not identity).
     */
    public function compact(): string
    {
        return $this->value;
    }

    public function format(IdentityCardFormat $format = IdentityCardFormat::Raw): string
    {
        return match ($format) {
            IdentityCardFormat::Raw => $this->value,
            IdentityCardFormat::Masked => Mask::window($this->value),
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
