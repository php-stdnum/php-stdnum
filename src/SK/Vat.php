<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SK;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\SK\Internal\VatFaker;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\SerializesIdentifier;
use Stdnum\Support\VatSeparators;
use Stdnum\Verification\ExistenceVerifiable;
use Stringable;

/**
 * Slovak VAT number (IČ DPH) value object.
 *
 * A standalone national VAT validator — usable directly, and the node the
 * {@see \Stdnum\EU\Vat} dispatcher routes `SK…` to. An IČ DPH is `SK` + **ten
 * digits**, and that is the whole of the enforced rule: the current issuer
 * interfaces retrieved describe syntax alone. The Faker separately selects the
 * historical issuer-approved November 2020 construction (docs/reference/sk.md#sk-vat-provenance).
 *
 * ## Length of the VAT field
 *
 * Finančná správa's current control-statement schema (`kv_dph_2025.xsd`, in force
 * from 1 January 2025) defines the element «Identifikacne cislo platitela dane z
 * pridanej hodnoty v tuzemsku» with the pattern `SK\d{10}` («Vyzaduje sa format
 * SK##########»), its control-statement page says «Pri zadávaní tuzemského IČ DPH je
 * potrebné dodržať správny formát (SK9999999999)», and its VAT-return and
 * control-statement e-forms refuse an IČ DPH that is not «práve 10 cifier». Every
 * one of the 353,821 IČ DPH in the issuer's published registers of VAT payers
 * (current, deleted, pending deregistration; 2026-10-27) has ten digits.
 *
 * ## Issuing authority and field identity
 *
 * Finančná správa SR, *Integračné rozhranie* (the e-kasa integration
 * specification), 2022-11-04, **§3.3.12.8 `IcDph`**:
 *
 * > «Atribút "IcDph" predstavuje identifikačné číslo pre daň, ktoré bolo
 * > pridelené daňovým úradom osobám registrovaným pre daň z pridanej hodnoty.»
 * > Dĺžka: 10 až 12 znakov · Povolené hodnoty: `SK[0-9]{8,10}` · Príklad:
 * > `SK2004567890`
 *
 * (Its eight-to-ten-digit pattern contradicts the same section's prose, «a teda IČ
 * DPH tvorí 12 znakov», and the issuer's forms above; the length is theirs.)
 *
 * — *"the IcDph attribute is the identification number for tax assigned by the
 * tax office to persons registered for value added tax"*. Identity is
 * unambiguous: the **preceding** §3.3.12.7 `Dic` carries the DIČ separately, as
 * «daňové identifikačné číslo podnikateľa», `[0-9]{10}`. So the sentence that
 * states the domain is the sentence that names *this* identifier.
 *
 * ## Scope of the historical checksum
 *
 * The e-kasa field illustration has remainder six modulo eleven. It is a
 * placeholder. It provides no evidence of an issued exception.
 *
 * The historical construction is published: the Member-State-authorised BMF
 * November 2020 document gives whole-number divisibility by 11 and digit ranges.
 * This supports the Faker subset, but does not establish an exhaustive rejecting
 * rule across all historical and current issuance or reconcile the e-kasa example.
 *
 * DG TAXUD's FS-TIN v7.00 describes the ten-digit DIČ separately and calls it
 * structure-only. That is a different identifier: its table cannot establish
 * whether the VAT number universally requires a check. Current validation keeps
 * its existing syntax policy while the generation domain uses the documented
 * historical construction. The gap is exhaustive applicability, not the absence
 * of any published formation rule.
 *
 * **The residual, declared in both directions** [UNSOURCED:sk-vat-no-checkdigit].
 * What this costs: every `SK` + 10-digit string is structurally valid. All 353,821
 * IČ DPH in the issuer's registers are divisible by 11, so roughly ten in every
 * eleven accepted bodies are of a kind those registers did not contain. The
 * published historical construction is not imposed as a universal current rule,
 * and the type offers a caller no
 * offline evidence beyond the shape. Existence is deferred to
 * VIES ({@see \Stdnum\Verification\ExistenceVerifiable}), which is the backstop
 * Vat and online verification relies on. Accepting too much is the recoverable error; rejecting an
 * issued number is not.
 *
 * `python-stdnum` additionally requires a non-zero first digit and a third digit
 * in `{2,3,4,7,8,9}`. They are not enforced as current rejection rules. The November 2020 BMF
 * publication records both with Member-State approval; that historical construction
 * supplies the Faker subset, while the current Finančná správa structure table
 * states none for SK and does not establish their exhaustive present applicability.
 *
 * This is deliberately **not** a `SemanticExtractor`: a valid IČ DPH is a plain
 * sequence carrying no birth date or gender.
 *
 * ## The person facet (docs/development/architecture.md#registry-and-detection)
 *
 * A natural person can be an IČ DPH VAT payer (§4 zákona č. 222/2004 Z. z.;
 * authority person=T), so `Kind::Person` is in the maximal set (docs/development/architecture.md#registry-and-detection), beside
 * `Kind::Company`. The authority is **SILENT** on the IČ DPH as a tax identifier and
 * the digits carry **no offline discriminator** between an entity and a natural
 * person, so the facet is a per-value possibility, not a fact — recorded as
 * [UNSOURCED:sk-vat-person-possibility].
 *
 * Input may carry `.` `/` `,` `-` separators, whitespace and a leading `SK`
 * prefix; all are normalized to the bare ten digits.
 *
 * Rules, sources and grades: docs/reference/sk.md#sk-vat-provenance
 *
 * @link https://www.bmf.gv.at/dam/jcr:d6794f8f-d321-43df-9840-1a841f9bf5dc/BMF_UID_Konstruktionsregeln_Stand_November%202020.pdf BMF — issuer-approved November 2020 historical generation subset, p29
 * @link https://www.slov-lex.sk/static/SK/ZZ/2004/222/20260101.html Národná rada Slovenskej republiky, via Slov-Lex — Zákon č. 222/2004 Z. z. o dani z pridanej hodnoty, § 4 ods. 4, 6, 7, 12 (znenie účinné od…
 * @link https://www.financnasprava.sk/_img/pfsedit/Dokumenty_PFS/Infoservis/Aktualne_informacie/dph/2016/2016.03.21_IC_DPH_EU.pdf Finančná správa Slovenskej republiky — Štruktúra identifikačných čísel DPH členských štátov EU (21.03.2016)
 * @link https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/slovak-republic-tin.pdf Finančné riaditeľstvo SR / Slovak Republic, via the OECD AEO… — Jurisdiction's name: Slovak Republic — Information on Tax Identification Numbers, Section…
 * @link https://www.slov-lex.sk/static/SK/ZZ/2003/461/20260701.html Národná rada Slovenskej republiky, via Slov-Lex — Zákon č. 461/2003 Z. z. o sociálnom poistení, § 235 ods. 1
 */
#[NumberType(
    iso: Iso::SK,
    kind: Kind::Vat,
    name: 'Slovak VAT',
    localName: 'Identifikačné číslo pre daň z pridanej hodnoty',
    abbreviation: 'IČ DPH',
    additionalKinds: [Kind::Company, Kind::Person],
)]
final readonly class Vat implements Detectable, NationalVatNumber, Fakeable, Formattable, ExistenceVerifiable, JsonSerializable, Stringable
{
    use SerializesIdentifier;

    /** Body digits: `SK\d{10}` (Finančná správa, kv_dph_2025.xsd; Slovak VAT syntax and control scope). */
    private const DIGITS = 10;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidVatException::inputTooLarge($value);
            }

            $normalized = VatSeparators::strip($value);
            if (str_starts_with($normalized, 'SK')) {
                $normalized = substr($normalized, 2);
            }

            if (! ctype_digit($normalized)) {
                throw InvalidVatException::invalidFormat($normalized);
            }
            // `SK\d{10}` — the issuer's own schema and forms (kv_dph_2025.xsd), and
            // the ONLY rejecting rule this type has. There is deliberately no
            // check-digit step after it: see the class docblock and Slovak VAT syntax and control scope.
            if (strlen($normalized) !== self::DIGITS) {
                throw InvalidVatException::invalidLength($normalized);
            }

            $this->value = $normalized;
        } catch (InvalidVatException $e) {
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
        } catch (InvalidVatException) {
            return null;
        }
    }

    /**
     * National-only parse for the EU dispatcher (no prefix strip): a bare number
     * still leading with `SK` is a doubled prefix and is rejected.
     */
    public static function fromNationalNumber(#[\SensitiveParameter] string $number): self
    {
        try {
            if (InputBound::exceeds($number)) {
                throw InvalidVatException::inputTooLarge($number);
            }

            $normalized = VatSeparators::strip($number);
            if (str_starts_with($normalized, 'SK')) {
                throw InvalidVatException::invalidFormat($number);
            }

            return new self($normalized);
        } catch (InvalidVatException $e) {
            throw $e->forInput($number);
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
        } catch (InvalidVatException $e) {
            return $e->reason;
        }
    }

    /**
     * A successful structural match adds no checksum, date or table corroboration.
     *
     * @return list<Corroboration>
     */
    public static function corroboration(): array
    {
        return [];
    }

    /**
     * Generate the issuer-approved November 2020 construction subset.
     *
     * This selects nonzero-leading, third-digit2/3/4/7/8/9 numbers divisible11;
     * current validation remains syntax-only. now does not select an issuance
     * era and is ignored. No registration or allocation is promised. See sk.vat.
     */
    public static function fake(?int $seed = null, ?DateTimeImmutable $now = null): static
    {
        return VatFaker::build($seed);
    }

    public function value(): string
    {
        return $this->value;
    }

    /**
     * Canonical form: the ten digits, no separators.
     */
    public function compact(): string
    {
        return $this->value;
    }

    /**
     * VIES existence-check input: the Slovak country code (pure — no I/O).
     */
    public function existenceCountryCode(): string
    {
        return 'SK';
    }

    /**
     * VIES existence-check input: the national number (identical to the value).
     */
    public function existenceNationalNumber(): string
    {
        return $this->value;
    }

    public function format(VatFormat $format = VatFormat::Raw): string
    {
        return match ($format) {
            VatFormat::Raw => $this->value,
            // Mask every digit but the last. The old literal `9` assumed a
            // fixed ten-digit value; at eight or nine digits it emitted MORE
            // asterisks than the number has characters and revealed nothing —
            // derive the width from the value instead.
            VatFormat::Masked => Mask::revealTrailing($this->value, 1),
            VatFormat::Separated => 'SK'.$this->value,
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
