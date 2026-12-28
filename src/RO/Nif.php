<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO;

use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\RO\Internal\NifFaker;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Romanian **NIF** (număr de identificare fiscală) value object — the tax
 * identification number ANAF issues to a natural person who is **not** tax-resident
 * in Romania and therefore holds no CNP.
 *
 * This is a different identifier from the CNP ({@see Cnp\Cnp}), not a variant of
 * it. The jurisdiction-supplied Romania TIN sheet separates them explicitly:
 *
 *   > "A. The Personal Code (CNP) is issued by the Ministry of Internal Affairs…
 *   >  B. **Tax identification number (NIF) for tax non-resident persons in Romania
 *   >  is issued by the Tax Administration** only for tax purposes."
 *
 * and gives its structure under the heading "ROMANIA TIN2 NATURAL PERSONS -
 * ISSUED BY THE TAX ADMINISTRATION": thirteen digits, initial `9000` and nine
 * assigned decimal characters. Its table sample ends in 789; its specimen
 * certificate ends in 785 for the same body (docs/reference/ro.md#ro-nif-and-district-codes).
 *
 * The parser deliberately remains structure-only. It accepts both conflicting
 * authority specimens and therefore reports no checksum corroboration. This
 * permissive decision [UNSOURCED:ro-nif-no-checkdigit] admits tails that fail the
 * deployed ANAF equation; it avoids deciding which published specimen a holder
 * may present. No public personal-existence oracle resolves that conflict.
 *
 * Generation has a narrower, independently sourced domain. ANAF's D112 smart
 * form dated 7 September 2026 labels the 13-digit `cnp_asig` field "CNP / NIF"
 * and calls its `validateCNP` function, including for leading 9. That deployed
 * rule uses weights `2,7,9,1,4,6,3,5,8,2,7,9`, modulo 11, with 10 mapped to 1.
 * The separate D300 `isCnpNif` leading-9 branch repeats it. This is direct NIF
 * evidence: the rule is not imported solely from the neighbouring CNP.
 *
 * `fake()` draws eight digits after `9000` and computes that final control.
 * It encodes no date, sex, county or allocation. The certificate specimen fits
 * the deployed equation. The table specimen has the same body and a different
 * final digit. The parser accepts both published forms.
 *
 * Input may carry whitespace and `-` separators; both are stripped.
 *
 * Rules, sources and grades: docs/reference/ro.md#ro-nif-and-district-codes
 *
 * @link https://static.anaf.ro/static/10/Anaf/Declaratii_R/AplicatiiDec/D112_XML_2026_0726_070926.pdf ANAF D112 smart form: cnp_asig field and validateCNP
 * @link https://static.anaf.ro/static/10/Anaf/Declaratii_R/AplicatiiDec/D300_v12.0.2_12022026.pdf ANAF D300 smart form: explicit isCnpNif leading-9 branch
 * @link https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/romania-tin.pdf Romania (ANAF / Ministerul Finanțelor), via the OECD AEOI po… — Jurisdiction's name: Romania — Information on Tax Identification Numbers (Section I §1.B…
 * @link https://static.anaf.ro/static/10/Anaf/cod_procedura/Cod_Procedura_Fiscala_2023.htm Agenția Națională de Administrare Fiscală (ANAF), consolidat… — Legea nr. 207/2015 privind Codul de procedură fiscală, ART. 82 alin. (1) lit. e)
 * @link https://static.anaf.ro/static/10/Anaf/legislatie/Cod_fiscal_norme_2023.htm Agenția Națională de Administrare Fiscală (ANAF), consolidat… — Legea nr. 227/2015 privind Codul fiscal, ART. 318 alin. (1)
 */
#[NumberType(
    iso: Iso::RO,
    kind: Kind::Tax,
    name: 'NIF',
    localName: 'număr de identificare fiscală',
    abbreviation: 'NIF',
    additionalKinds: [Kind::Person],
)]
final readonly class Nif implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NifFormat::class;

    public string $value;

    /**
     * The nine tax-authority-assigned characters (positions 5–13). The parser
     * accepts their full alphabet; generation additionally computes a control.
     */
    public string $assigned;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidNifException::inputTooLarge($value);
            }

            $normalized = preg_replace('/[\s\-]+/', '', $value) ?? $value;

            if ($normalized === '' || ! ctype_digit($normalized)) {
                throw InvalidNifException::invalidFormat($normalized);
            }

            if (strlen($normalized) !== 13) {
                throw InvalidNifException::invalidLength($normalized);
            }

            // C1 → 9. The sheet states it twice: in the structure table and in the
            // prose ("The first digit of it is always '9'").
            if ($normalized[0] !== '9') {
                throw InvalidNifException::invalidComponent($normalized);
            }

            // C2, C3, C4 → 0.
            if (substr($normalized, 1, 3) !== '000') {
                throw InvalidNifException::invalidComponent($normalized);
            }

            $this->value = $normalized;
            $this->assigned = substr($normalized, 4);
        } catch (InvalidNifException $e) {
            throw $e->forInput($value);
        }
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    /**
     * Generate the 9000-prefixed subset satisfying ANAF D112's deployed NIF
     * control. The broader parser still accepts both published specimens.
     */
    public static function fake(?int $seed = null, ?\DateTimeImmutable $now = null): static
    {
        return NifFaker::build($seed);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidNifException) {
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
        } catch (InvalidNifException $e) {
            return $e->reason;
        }
    }

    /**
     * Corroboration surface: **empty**. This parser deliberately checks only
     * the published structure, leaving the conflicting authority specimens
     * accepted. It does not enforce the deployed-form checksum used by fake(),
     * and therefore cannot claim checksum corroboration.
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
     * Canonical form: the fixed 13 digits, no separators.
     */
    public function compact(): string
    {
        return $this->value;
    }

    public function format(NifFormat $format = NifFormat::Raw): string
    {
        return match ($format) {
            NifFormat::Raw => $this->value,
            NifFormat::Masked => Mask::window($this->value),
            NifFormat::Separated => sprintf(
                '%s %s %s',
                substr($this->value, 0, 1),
                substr($this->value, 1, 3),
                $this->assigned,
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
