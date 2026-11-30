<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\RO\Cnp;

/**
 * Independent mulberry32 output vectors pin unsigned arithmetic.
 * CNP fixtures separately pin the legal sequence range and checksum.
 *
 * CNPs were constructed by the same checksum algorithm that lives in
 * src/RO/Cnp/Internal/Checksum.php, so the algorithm — not any oracle — is truth.
 *
 * Years for S=7/8 vectors are chosen well away from "now ± 1" to avoid
 * sliding-window cross-year flakiness:
 *   YY = 85 → 1985 (clearly past, sliding to 1900s)
 *   YY = 10 → 2010 (clearly past, sliding to 2000s)
 *   YY = 05 → 2005 (clearly past, sliding to 2000s)
 */
final class TestVectors
{
    /**
     * Fixed reference "now" used by every age- and sliding-window-sensitive
     * test. Inject explicitly via the `now` named arg so that tests stay
     * stable across calendar years.
     */
    public const NOW_REFERENCE_ISO = '2026-06-15';

    /**
     * Valid CNPs, indexed by descriptive label.
     *
     * @var array<string, string>
     */
    public const VALID_CNPS = [
        'S=1 M 1985 Alba 01'         => '1850314011238',
        'S=2 F 1990 Iasi 22'         => '2901105224561',
        'S=3 M 1850 Cluj 12'         => '3500620127897',
        'S=4 F 1875 Vrancea 39'      => '4750903393211',
        'S=5 M 2005 Brasov 08'       => '5050715081005',
        'S=6 F 2010 Dambovita 15'    => '6101231155558',
        'S=7 M YY85 (sliding 1985)'  => '7850418122001',
        'S=8 F YY10 (sliding 2010)'  => '8100822123001',
        'S=8 F YY05 (sliding 2005)'  => '8050214324443',
        'S=1 M 1980 Bucuresti 40'    => '1800530401112',
        'S=2 F 1995 Buc Sector1 41'  => '2950110412221',
        'S=5 M 2003 Buc Sector6 46'  => '5030405463333',
        'S=1 M 1970 Calarasi 51'     => '1701025516660',
        'S=2 F 1988 Giurgiu 52'      => '2880701527770',
        'S=5 M 2025 Cod Unificat 70' => '5250115708889',
        'Leap 29-02-1992 Cluj'       => '1920229121001',
        'Pre-1980 JJ=47 (valid)'     => '1750101471005',
        // Boundary: Bucharest sector 7 (JJ=47) abolished "de la data de 4 august
        // 1979" (Anexa 80 / Decree 284/1979). 3 Aug 1979 is the LAST valid day.
        'JJ=47 last valid day 1979-08-03' => '1790803471017',
    ];

    /**
     * The ANAF non-resident NIF specimen published in the Romania TIN sheet under
     * *"ROMANIA TIN2 NATURAL PERSONS - ISSUED BY THE TAX ADMINISTRATION"*. It is
     * **not** a CNP and must never validate as one: the same sheet gives the CNP's
     * first digit as *"In the range 1...8"*. See {@see \Stdnum\RO\Nif} (Individual tax number (NIF) and CNP districts).
     */
    public const NIF_SPECIMEN = '9000123456789';

    /**
     * District codes 80..83 — listed as assignable by the Romania TIN sheet
     * (*"can only take the values 01 to 47, 51 and 52, 70 or 80 to 83"*) with no
     * published meaning. Check digits computed from the CNP algorithm, not read
     * back from the validator.
     *
     * @var list<string>
     */
    public const UNRESOLVED_DISTRICT = [
        '5010101800019',
        '5010101810016',
        '5010101820013',
        '5010101830010',
    ];

    /**
     * Invalid CNPs grouped by expected InvalidCnpReason.
     *
     * @var array<string, list<array{value: string, why: string}>>
     */
    public const INVALID_CNPS = [
        'invalid_format' => [
            ['value' => '185031401123',   'why' => 'length 12'],
            ['value' => '18503140112388',  'why' => 'length 14'],
            ['value' => '1850314A11238',   'why' => 'letter in position 8'],
            ['value' => '',                'why' => 'empty'],
            ['value' => '             ',   'why' => 'whitespace only → strips to empty'],
        ],
        'invalid_gender' => [
            ['value' => '0850314121238', 'why' => 'S=0'],
            // S=9 is the ANAF NIF, a different identifier with its own validator
            // (Stdnum\RO\Nif). There is no option that makes it a CNP (Individual tax number (NIF) and CNP districts).
            ['value' => '9850314121234', 'why' => 'S=9 is the NIF, not a CNP'],
            ['value' => '9000123456789', 'why' => 'the published NIF specimen is not a CNP'],
        ],
        'invalid_date' => [
            ['value' => '1851314121230', 'why' => 'month 13'],
            ['value' => '1850014121239', 'why' => 'month 00'],
            ['value' => '1850132121238', 'why' => 'day 32'],
            ['value' => '1910229121239', 'why' => '29 Feb on non-leap year 1991'],
        ],
        'invalid_county' => [
            ['value' => '1850314001230', 'why' => 'JJ=00'],
            ['value' => '1850314491234', 'why' => 'JJ=49 unallocated'],
            ['value' => '1850314501233', 'why' => 'JJ=50 unallocated'],
            ['value' => '1850314531235', 'why' => 'JJ=53 unallocated'],
            ['value' => '1850314991237', 'why' => 'JJ=99 (Microsoft DLP heuristic but unallocated)'],
            ['value' => '5010101840016', 'why' => 'JJ=84, one past the listed 80..83 (Individual tax number (NIF) and CNP districts)'],
        ],
        'defunct_county' => [
            ['value' => '1790804471011', 'why' => 'JJ=47 on 1979-08-04, the first day sectors 7/8 no longer existed (abolition date, exclusive)'],
            ['value' => '1790901470013', 'why' => 'JJ=47 on 1979-09-01 (accepted under the earlier, unsourced 1979-12-19 cutoff)'],
            ['value' => '2900515482009', 'why' => 'JJ=48 with date 1990-05-15'],
        ],
        // NNN sequence 000 is outside the authority domain 001-999 (HG 255/2024
        // Art. 153(6)(b): "un număr de secvenţă, între 001 şi 999"). Both are
        // otherwise valid (real date, real county, correct check digit), so the
        // sole failure is the sequence. python-stdnum accepts 000 (no such check).
        'invalid_sequence' => [
            ['value' => '1900101010003', 'why' => 'NNN=000, S=1 1990-01-01 JJ=01'],
            ['value' => '2900101220001', 'why' => 'NNN=000, S=2 1990-01-01 JJ=22 (Iași)'],
        ],
        'invalid_checksum' => [
            // Valid '1850314011238' (last digit 8) with last digit changed to 3.
            ['value' => '1850314011233', 'why' => 'last digit forced to 3 (correct = 8)'],
        ],
    ];

    /**
     * Age boundary CNPs referenced against NOW_REFERENCE_ISO (2026-06-15).
     */
    public const AGE_BOUNDARY_CNPS = [
        '18_exact'    => '5080615121007',  // born 2008-06-15 → 18 years on 2026-06-15
        'just_under_18' => '5080616121001', // born 2008-06-16 → 1 day shy of 18
        '14_exact'    => '5120615121004',  // born 2012-06-15 → 14 years on 2026-06-15
        'just_under_14' => '5120616121007', // born 2012-06-16 → 1 day shy of 14
    ];

    /**
     * Sliding-window boundary CNPs. Same S=7 CNP, different `now`, different year.
     */
    public const FOREIGN_RESIDENT_BOUNDARY = [
        'S=7 YY=27' => '7270418122008',  // candidate2000=2027; now=2026 → 1927; now=2027 → 2027
        'S=7 YY=26' => '7260418122001',  // candidate2000=2026; now=2026 → 2026
    ];

    /**
     * Mulberry32 PRNG outputs for seed=42. Hardcoded with 17 significant
     * digits to round-trip IEEE 754 doubles. The PRNG must produce these
     * exact values, or the pinned generation vectors break.
     *
     * @var list<float>
     */
    public const MULBERRY32_SEED_42_FIRST_10_FLOATS = [
        0.60110375192016363,
        0.44829055899754167,
        0.85246579349040985,
        0.66973404143936932,
        0.17481389874592423,
        0.52659254218451679,
        0.27322799433022738,
        0.62474465393461287,
        0.86547464830800891,
        0.47231705510057509,
    ];

    /**
     * @var list<int>
     */
    public const MULBERRY32_SEED_42_FIRST_10_INTS_0_99 = [
        60, 44, 85, 66, 17, 52, 27, 62, 86, 47,
    ];

    /**
     * @var list<float>
     */
    public const MULBERRY32_SEED_123_FIRST_10_FLOATS = [
        0.78725162334740162,
        0.17854356556199491,
        0.49531551403924823,
        0.23136196262203157,
        0.37579160206951201,
        0.83335384400561452,
        0.86368055245839059,
        0.92909362586215138,
        0.78429228742606938,
        0.40909337974153459,
    ];

    /**
     * End-to-end Faker outputs. `Cnp::fake` is called with the named args
     * shown in the key, `now` is always NOW_REFERENCE_ISO.
     *
     * Sequence numbers are drawn from 1 through 999. For seed 42 the sequence
     * is 1 + floor(0.66973404… × 999) = 670, with weighted check digit 4.
     */
    public const FAKER_SEED_42_DEFAULTS = '2700925426704';
    public const FAKER_SEED_123_DEFAULTS = '2430628252323';
    public const FAKER_FEMALE_25_30_SEED_1 = '2990321015276';
}
