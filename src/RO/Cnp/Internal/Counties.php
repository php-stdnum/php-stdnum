<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Internal;

use Stdnum\RO\Cnp\Enum\CountyKind;
use Stdnum\RO\Cnp\ValueObject\County;

/**
 * @internal Static county registry indexed by CNP positions 8-9 (JJ).
 *
 * Source: Romanian alphabetical county order (CNP standard) + ISO 3166-2:RO.
 * Codes 47-48 are the former Bucharest sectors 7-8, abolished 4 August 1979;
 * their isoCode still maps to 'B' (Bucharest), but kind is DefunctSector.
 * Code 70 is the SIIEASC unified code — the one code a Romanian authority names
 * directly (MAI: *"codurile numerice personale generate automat de către Sistemul
 * Informatic Integrat pentru Emiterea Actelor de Stare Civilă, conțin codul unic
 * 70 pentru orice înregistrare"*); isoCode is intentionally null.
 *
 * Codes **80–83** are accepted with kind `Unresolved` (docs/reference/ro.md#ro-nif-and-district-codes). The
 * jurisdiction-supplied Romania TIN sheet — which names the identifier, *"The
 * Personal Code (CNP) is issued by the Ministry of Internal Affairs"* — states the
 * field *"can only take the values 01 to 47, 51 and 52, 70 or 80 to 83"*. It does
 * not say what 80–83 mean, and no Romanian authority publishes any county-code
 * list at all: OUG 97/2005 art. 6 alin. (3), in its wording before 2023-02-03,
 * kept the values in internally distributed *"listele conținând codurile
 * numerice personale precalculate"*; since OG 12/2023 the text in force has the
 * CNP generated automatically (art. 6 alin. (1^1): *"C.N.P. se generează
 * automat prin intermediul Sistemului informatic integrat pentru emiterea
 * actelor de stare civilă"*), by D.G.E.P. as sole administrator (alin. (3)). So
 * the codes are admitted on the authority that lists them and given no invented
 * name, county or ISO subdivision.
 */
final class Counties
{
    /**
     * The date Bucharest sectors 7 and 8 (JJ ∈ {47, 48}) were abolished:
     * **"de la data de 4 august 1979"**, as Anexa 80 to the civil-status
     * methodology approved by HG 64/2011 records it, after Decree of the State
     * Council no. 284 of 31 July 1979. The decree, published in Buletinul Oficial
     * no. 69 of 1 August 1979, organises Bucharest in six sectors and states no
     * date of effect; the methodology, repealed from 24 September 2025 (HG 255/2024
     * art. 8 as amended by HG 232/2025, with Legea 119/1996 art. 2(4^3)), remains
     * the historical record of the abolition. The date is
     * [CORROBORATED:ro-cnp-defunct-sector-cutoff] (ro.cnp, ro.cnp).
     * The boundary is EXCLUSIVE — 4 August 1979 is the first day the sectors no
     * longer existed, so the last valid birth date for codes 47/48 is 3 August
     * 1979. A birth date on or after this constant is rejected (an earlier,
     * unsourced 1979-12-19 value was corrected to it).
     */
    public const DEFUNCT_SECTOR_ABOLISHED_DATE = '1979-08-04';

    /**
     * @var array<string, County>|null
     */
    private static ?array $map = null;

    public static function find(#[\SensitiveParameter] string $jj): ?County
    {
        return self::map()[$jj] ?? null;
    }

    /**
     * @return array<string, County>
     */
    public static function all(): array
    {
        return self::map();
    }

    /**
     * Ordered list of every valid JJ as a zero-padded string. Always
     * returns string values regardless of PHP's int-key coercion so the
     * Faker can iterate deterministically.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn (County $c): string => $c->code, array_values(self::map()));
    }

    /**
     * @return array<string, County>
     */
    private static function map(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        $map = [];
        foreach (self::table() as $row) {
            [$code, $name, $nameAscii, $iso, $kind] = $row;
            $map[$code] = new County($code, $name, $nameAscii, $iso, $kind);
        }

        return self::$map = $map;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string|null, 4: CountyKind}>
     */
    private static function table(): array
    {
        return [
            ['01', 'Alba', 'Alba', 'AB', CountyKind::County],
            ['02', 'Arad', 'Arad', 'AR', CountyKind::County],
            ['03', 'Argeș', 'Arges', 'AG', CountyKind::County],
            ['04', 'Bacău', 'Bacau', 'BC', CountyKind::County],
            ['05', 'Bihor', 'Bihor', 'BH', CountyKind::County],
            ['06', 'Bistrița-Năsăud', 'Bistrita-Nasaud', 'BN', CountyKind::County],
            ['07', 'Botoșani', 'Botosani', 'BT', CountyKind::County],
            ['08', 'Brașov', 'Brasov', 'BV', CountyKind::County],
            ['09', 'Brăila', 'Braila', 'BR', CountyKind::County],
            ['10', 'Buzău', 'Buzau', 'BZ', CountyKind::County],
            ['11', 'Caraș-Severin', 'Caras-Severin', 'CS', CountyKind::County],
            ['12', 'Cluj', 'Cluj', 'CJ', CountyKind::County],
            ['13', 'Constanța', 'Constanta', 'CT', CountyKind::County],
            ['14', 'Covasna', 'Covasna', 'CV', CountyKind::County],
            ['15', 'Dâmbovița', 'Dambovita', 'DB', CountyKind::County],
            ['16', 'Dolj', 'Dolj', 'DJ', CountyKind::County],
            ['17', 'Galați', 'Galati', 'GL', CountyKind::County],
            ['18', 'Gorj', 'Gorj', 'GJ', CountyKind::County],
            ['19', 'Harghita', 'Harghita', 'HR', CountyKind::County],
            ['20', 'Hunedoara', 'Hunedoara', 'HD', CountyKind::County],
            ['21', 'Ialomița', 'Ialomita', 'IL', CountyKind::County],
            ['22', 'Iași', 'Iasi', 'IS', CountyKind::County],
            ['23', 'Ilfov', 'Ilfov', 'IF', CountyKind::County],
            ['24', 'Maramureș', 'Maramures', 'MM', CountyKind::County],
            ['25', 'Mehedinți', 'Mehedinti', 'MH', CountyKind::County],
            ['26', 'Mureș', 'Mures', 'MS', CountyKind::County],
            ['27', 'Neamț', 'Neamt', 'NT', CountyKind::County],
            ['28', 'Olt', 'Olt', 'OT', CountyKind::County],
            ['29', 'Prahova', 'Prahova', 'PH', CountyKind::County],
            ['30', 'Satu Mare', 'Satu Mare', 'SM', CountyKind::County],
            ['31', 'Sălaj', 'Salaj', 'SJ', CountyKind::County],
            ['32', 'Sibiu', 'Sibiu', 'SB', CountyKind::County],
            ['33', 'Suceava', 'Suceava', 'SV', CountyKind::County],
            ['34', 'Teleorman', 'Teleorman', 'TR', CountyKind::County],
            ['35', 'Timiș', 'Timis', 'TM', CountyKind::County],
            ['36', 'Tulcea', 'Tulcea', 'TL', CountyKind::County],
            ['37', 'Vaslui', 'Vaslui', 'VS', CountyKind::County],
            ['38', 'Vâlcea', 'Valcea', 'VL', CountyKind::County],
            ['39', 'Vrancea', 'Vrancea', 'VN', CountyKind::County],
            ['40', 'București', 'Bucuresti', 'B', CountyKind::BucharestMunicipality],
            ['41', 'București Sector 1', 'Bucuresti Sector 1', 'B', CountyKind::BucharestSector],
            ['42', 'București Sector 2', 'Bucuresti Sector 2', 'B', CountyKind::BucharestSector],
            ['43', 'București Sector 3', 'Bucuresti Sector 3', 'B', CountyKind::BucharestSector],
            ['44', 'București Sector 4', 'Bucuresti Sector 4', 'B', CountyKind::BucharestSector],
            ['45', 'București Sector 5', 'Bucuresti Sector 5', 'B', CountyKind::BucharestSector],
            ['46', 'București Sector 6', 'Bucuresti Sector 6', 'B', CountyKind::BucharestSector],
            ['47', 'București Sector 7 (desființat)', 'Bucuresti Sector 7 (desfiintat)', 'B', CountyKind::DefunctSector],
            ['48', 'București Sector 8 (desființat)', 'Bucuresti Sector 8 (desfiintat)', 'B', CountyKind::DefunctSector],
            ['51', 'Călărași', 'Calarasi', 'CL', CountyKind::County],
            ['52', 'Giurgiu', 'Giurgiu', 'GR', CountyKind::County],
            ['70', 'Cod unificat', 'Cod unificat', null, CountyKind::Unified],
            ['80', 'Cod nedocumentat', 'Cod nedocumentat', null, CountyKind::Unresolved],
            ['81', 'Cod nedocumentat', 'Cod nedocumentat', null, CountyKind::Unresolved],
            ['82', 'Cod nedocumentat', 'Cod nedocumentat', null, CountyKind::Unresolved],
            ['83', 'Cod nedocumentat', 'Cod nedocumentat', null, CountyKind::Unresolved],
        ];
    }
}
