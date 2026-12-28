<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Algorithm\Iso7064Mod11_10;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\DE\Internal\IdNrFaker;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\UnsupportedIdentifiers;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * German Steuerliche Identifikationsnummer (IdNr / Steuer-IdNr) value object —
 * the lifelong personal tax number assigned by the Bundeszentralamt für Steuern.
 *
 * Eleven digits carrying no personal information. Two rules are enforced, both
 * over the number's structure (there is no embedded date):
 *
 *   - a **digit-frequency** rule — among the first ten digits, exactly one digit
 *     recurs (twice or three times) and every other digit appears once — and the
 *     number does not begin with zero;
 *   - an **adjacency** rule — where a digit recurs three times, the three may
 *     not sit at directly consecutive positions (no `ddd` run), per BZSt;
 *   - the **ISO/IEC 7064 MOD 11,10** check digit (the eleventh), via the shared
 *     {@see Iso7064Mod11_10} primitive (docs/development/architecture.md#portability-and-shared-primitives).
 *
 * Germany has no universal personal identifier: the IdNr is tax-only and legally
 * ring-fenced from general-purpose use (docs/development/architecture.md#privacy-and-disclosure). It is nonetheless a personal
 * number that also serves as the individual tax number, so it registers under
 * both {@see Kind::Person} and {@see Kind::Tax}; it is distinct from the German
 * VAT number ({@see Vat}). Input may carry `.` `-` `/` `,` separators and
 * whitespace; all are normalized to 11 digits.
 *
 * Residual: a leading-zero IdNr (e.g. `02476291358`) is rejected as
 * `InvalidFormat`, since a real IdNr's first digit is 1–9; leading-`0` values
 * (used as a documented test class) therefore surface the generic format reason,
 * not a distinct "test-number" signal.
 *
 * Provenance: the 11-digit structure, the "exactly one repeat" rule and the
 * MOD 11,10 check are sourced (BZSt); see de.id_nr.
 *
 * Declared, not validated ({@see \Stdnum\Registry\UnsupportedIdentifiers}): the
 * Rentenversicherungsnummer (`de-versicherungsnummer`), recognised by its VKVV § 2
 * shape and check and reported as `unsupported_identifier_class`, and the 13-digit
 * ELSTER Steuernummer (`de-steuernummer-elster`), refused as `InvalidLength`.
 *
 * Rules, sources and grades: docs/reference/de.md#de-idnr-provenance
 *
 * @link https://download.elster.de/download/schnittstellen/Pruefung_der_Steuer_und_Steueridentifikatsnummer.pdf Bayerisches Landesamt für Steuern, ELSTER, 2 September 2026, section 2.2
 * @link https://www.gesetze-im-internet.de/ao_1977/__139a.html Bundesministerium der Justiz / Bundesamt fuer Justiz - Geset… — Abgabenordnung (AO) § 139a Identifikationsmerkmal
 * @link https://www.gesetze-im-internet.de/ao_1977/__139b.html Bundesministerium der Justiz / Bundesamt fuer Justiz - Geset… — Abgabenordnung (AO) § 139b Identifikationsnummer
 * @link https://www.gesetze-im-internet.de/ustg_1980/__27a.html Bundesministerium der Justiz / Bundesamt fuer Justiz - Geset… — Umsatzsteuergesetz (UStG) § 27a Umsatzsteuer-Identifikationsnummer
 * @link https://www.bzst.de/DE/Privatpersonen/SteuerlicheIdentifikationsnummer/steuerlicheidentifikationsnummer_node.html Bundeszentralamt fuer Steuern (BZSt) — Steuerliche Identifikationsnummer - Die Identifikationsnummer
 * @link https://ec.europa.eu/taxation_customs/document/download/72b3eef6-59a9-4755-b1d5-b86a7252655d_en European Commission, DG TAXUD - European TIN Portal — TAX IDENTIFICATION NUMBERS (TINs) Country Sheet: Germany (DE), Version 05/10/2015 (file TI…
 * @link https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/germany-tin.pdf OECD (jurisdiction-supplied by Germany) — Jurisdiction's name: Germany - Information on Tax Identification Numbers
 */
#[NumberType(
    iso: Iso::DE,
    kind: Kind::Person,
    name: 'Steuer-Identifikationsnummer',
    localName: 'Steuerliche Identifikationsnummer',
    abbreviation: 'IdNr',
    additionalKinds: [Kind::Tax],
)]
final readonly class IdNr implements Detectable, Formattable, Fakeable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = IdNrFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidIdNrException::inputTooLarge($value);
            }

            $normalized = preg_replace('/[\s\-.\/,]+/', '', $value) ?? $value;

            // Canonical guard order (docs/development/architecture.md#validation-and-typed-failures): character class (digits) before length,
            // then the structural no-leading-zero rule. So an empty or non-digit input
            // is InvalidFormat, a too-short digit string is InvalidLength, and a
            // full-length leading-zero value stays InvalidFormat (documented residual).
            if (! ctype_digit($normalized)) {
                // A twelve-character value with a letter in ninth place and the VKVV § 2
                // check digit is the pension-insurance Versicherungsnummer — a declared
                // class, not a typo. Its letter is what makes it non-digit, so it can only
                // be met here, at the format rejection (docs/development/architecture.md#validation-and-typed-failures).
                if (UnsupportedIdentifiers::isDeclaredClass(self::class, $normalized)) {
                    throw InvalidIdNrException::unsupportedIdentifierClass($normalized);
                }

                throw InvalidIdNrException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 11) {
                throw InvalidIdNrException::invalidLength($normalized);
            }
            if ($normalized[0] === '0') {
                throw InvalidIdNrException::invalidFormat($normalized);
            }

            // Among the first ten digits, exactly one digit must recur — twice or
            // three times — and every other digit appears exactly once.
            $firstTen = substr($normalized, 0, 10);
            $counts = array_count_values(str_split($firstTen));
            $repeated = array_filter($counts, static fn (int $c): bool => $c > 1);
            if (count($repeated) !== 1 || ! in_array(reset($repeated), [2, 3], true)) {
                throw InvalidIdNrException::invalidFormat($normalized);
            }

            // A tripled digit must not sit at three directly consecutive positions.
            // BZSt: "Existieren drei gleiche Ziffern an den Positionen 1 bis 10,
            // dürfen diese gleichen Ziffern niemals an direkt aufeinander folgenden
            // Stellen stehen." So a `ddd` run in the first ten is invalid, even
            // though the frequency rule alone would accept it. python-stdnum
            // omits this clause; a non-consecutive triple (e.g. BZSt's own
            // 65929970489) stays valid.
            if (preg_match('/(\d)\1\1/', $firstTen) === 1) {
                throw InvalidIdNrException::invalidFormat($normalized);
            }

            if (! Iso7064Mod11_10::isValid($normalized)) {
                throw InvalidIdNrException::invalidChecksum($normalized);
            }

            $this->value = $normalized;
        } catch (InvalidIdNrException $e) {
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
        } catch (InvalidIdNrException) {
            return null;
        }
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return self::tryParse($value) !== null;
    }

    /** Ordinary double-repeat subset; no embedded date, so `now` is ignored. */
    public static function fake(?int $seed = null, ?DateTimeImmutable $now = null): static
    {
        return IdNrFaker::build($seed);
    }

    /**
     * Non-throwing reason probe: null when valid, else the failure reason.
     */
    public static function check(#[\SensitiveParameter] string $value): ?InvalidReason
    {
        try {
            new self($value);

            return null;
        } catch (InvalidIdNrException $e) {
            return $e->reason;
        }
    }

    /**
     * Corroboration surface: the MOD 11,10 check digit only — no embedded date,
     * so a shallow (checksum-depth) match in `detect()` (docs/development/architecture.md#registry-and-detection).
     *
     * @return list<Corroboration>
     */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    public function value(): string
    {
        return $this->value;
    }

    /**
     * Canonical form: the fixed 11 digits, no separators.
     */
    public function compact(): string
    {
        return $this->value;
    }

    public function format(IdNrFormat $format = IdNrFormat::Raw): string
    {
        return match ($format) {
            IdNrFormat::Raw => $this->value,
            IdNrFormat::Masked => Mask::window($this->value),
            IdNrFormat::Separated => sprintf(
                '%s %s %s %s',
                substr($this->value, 0, 2),
                substr($this->value, 2, 3),
                substr($this->value, 5, 3),
                substr($this->value, 8, 3),
            ),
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
