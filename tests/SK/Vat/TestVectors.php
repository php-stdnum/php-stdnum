<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\SK\Vat;

/**
 * Slovak VAT (IČ DPH) test corpus.
 *
 * **`2004567890` is the one authority value here**: Finančná správa SR's e-kasa
 * integration specification §3.3.12.8 prints `SK2004567890` as the example of the
 * `IcDph` field. It is a FIELD-SYNTAX SPECIMEN, not an allocation assertion — it
 * proves the shape the authority admits, and says nothing about whether that
 * number was issued, which is why it is not in the reality corpus.
 *
 * Everything else is algorithm-constructed or a published specimen of a
 * *different* identifier: `1111111111` is the official Slovak ID-card/passport
 * SPECIMEN birth number (OECD/AEOI) and `7103194175` is a valid RČ — both are
 * here only because they are ten-digit strings, since the IČ DPH carries no
 * RČ semantics at all. No real VAT or birth numbers.
 *
 * The Finančná správa control-statement schema kv_dph_2025.xsd specifies SK
 * plus ten digits. The historical modulus is outside the universal parser
 * contract. The e-kasa example is a field illustration, not proof of issuance.
 *
 * Divergence from python-stdnum `sk/dph` is now wide and deliberate: it enforces
 * the mod-11 plus two unsourced digit gates (first ≠ 0; third ∈ {2,3,4,7,8,9}),
 * we enforce none of the three. Pinned in `tests/Oracle/fixtures/sk-vat.json`.
 */
final class TestVectors
{
    /**
     * The authority's own printed example of the `IcDph` field — Finančná správa
     * SR e-kasa §3.3.12.8, «Príklad: SK2004567890». `2004567890 mod 11 = 6`, so
     * the published example is not divisible by eleven.
     */
    public const PUBLISHED = '2004567890';

    /**
     * Valid: the authority's printed example, plus ten-digit bodies. `1111111111`
     * and `7103194175` additionally happen to be a published ID specimen and a valid
     * RČ; they are accepted here purely as digit strings of the permitted width.
     */
    public const VALID = ['2004567890', '1122334455', '1111111111', '7103194175', '0000000000'];

    /**
     * Valid for php-stdnum, rejected by python-stdnum — the permissive
     * divergences:
     *  - `0000000011`: leading zero (python requires a non-zero first digit);
     *  - `1100000000`: third digit 0 (python requires the third ∈ {2,3,4,7,8,9});
     *  - `2004567890`: the AUTHORITY'S OWN EXAMPLE, which python rejects on the
     *    mod-11 it still enforces — the authority example fails that check;
     *  - `5085248698`: not divisible by 11, so python rejects it;
     *  - `8501010090`: not divisible by 11 either, but python accepts it through
     *    `rc.is_valid`'s retired mod-10 exception — the same verdict for a
     *    different reason, kept here as a value no modulus would admit.
     */
    public const VALID_DIVERGENT = ['0000000011', '1100000000', '2004567890', '5085248698', '8501010090'];

    /**
     * Accepted input forms that normalize to the canonical ten digits: [input,
     * canonical]. Separators, whitespace and a leading `SK` prefix are handled.
     */
    public const NORMALIZES = [
        ['SK2004567890', '2004567890'],
        ['SK1122334455', '1122334455'],
        ['SK 1122 334 455', '1122334455'],
        ['1122334455', '1122334455'],
        ['SK 200 456 7890', '2004567890'],
    ];

    /**
     * The parser has no checksum failure for this identifier.
     *
     * @var list<string>
     */
    public const INVALID_CHECKSUM = [];

    /**
     * Not ten body digits -> InvalidLength: seven, eight and nine digits below it,
     * eleven above the required width.
     */
    public const INVALID_LENGTH = ['1234567', '12345678', '123456789', '11223344550'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['508524869A', ''];

    /**
     * Verdict divergence: a leading-zero number not divisible by 11. We ACCEPT it
     * (neither the leading-zero gate nor the modulus is ours to enforce);
     * python-stdnum rejects it at invalid_format via its unsourced leading-zero
     * gate.
     */
    public const VALID_DIVERGENT_LEADING_ZERO = '0000000010';
}
