<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Global\Mic;

/**
 * Independent vectors authored before Mic exists. No registry is bundled.
 *
 * ISO 10383 RA FAQ, January 2023, pp3–5: the fictional ABCD operating MIC
 * and ABCO segment MIC share the same four-character uppercase alphanumeric
 * grammar. The alphabet also appears in the RA's separately published XSD.
 *
 * @link https://www.iso20022.org/sites/default/files/2023-01/FAQ_ISO_10383_January2023.pdf
 * @link https://www.iso20022.org/sites/default/files/ISO10383_MIC/ISO10383_MIC.xsd
 */
final class TestVectors
{
    /** @var list<string> Published fictional illustrations, not assignment evidence. */
    public const FICTIONAL = ['ABCD', 'ABCO'];

    /**
     * Small source specimens, read from the public RA CSV on 2026-11-12.
     * Publication 2026-11-09; modifications effective 2026-11-23. These are
     * lexical test specimens, never a current-status/market-directory service.
     *
     * XNAS is OPRT; XNGS and XNCM are SGMT with XNAS as operating MIC.
     * XTK1 is SGMT with XJPX as operating MIC. PJCX is marked EXPIRED.
     * 360T, 24EX and 4AXE are digit-bearing OPRT examples.
     *
     * @link https://www.iso20022.org/sites/default/files/ISO10383_MIC/ISO10383_MIC.csv
     *
     * @var list<string>
     */
    public const REGISTER_SPECIMENS = ['XNAS', 'XNGS', 'XNCM', 'XTK1', 'PJCX', '360T', '24EX', '4AXE'];

    /** @var list<string> Constructed grammar specimens; no registration claim. */
    public const LEXICAL = ['0000', '0001', '9999', 'AAAA', 'ZZZZ', 'IIII', 'OOOO', 'IO01', '0A0Z', 'A000', 'XXXX'];

    /**
     * Four draws indexed into 0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ. Derived
     * arithmetically from the frozen mulberry32 float vectors in
     * tests/RO/Cnp/TestVectors.php, never by invoking Mic::fake().
     * Seed42 indices: 21,16,30,24; seed123: 28,6,17,8.
     *
     * @var array<int, string>
     */
    public const FAKER = [42 => 'LGUO', 123 => 'S6H8'];
}
