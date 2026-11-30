# Brunei Darussalam

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="bn-poskod-provenance"></a>

## Brunei postcode

`bn.poskod` · `Stdnum\BN\Poskod`

`bn.poskod` qualifies the Brunei postcode field. The Postal Services Department names its national scheme “GARIS PANDU SKIM POSKOD NEGARA BRUNEI DARUSSALAM”. Its formation diagram assigns a letter each to district and mukim, then two digits each to village/area and delivery office. The “KOD DAERAH” table assigns B to Brunei Muara, K to Belait, T to Tutong and P to Temburong. The second edition records Saba examples BR1126, BR1326 and BR1926. [Postal Services Department, second edition, pp. 3–4 and Mukim Saba](https://www.skn.gov.bn/Help/Buku_Poskod_Edisi_ke2.pdf)

The UPU field labelled “Postcode” specifies “6 alphanumeric characters (2 letters, 4 digits)”. BT2328, BA1511 and KA1131 illustrate ordinary, major-customer and box deliveries. [UPU Brunei Darussalam](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/brnEn.pdf)

**SOURCED.** The first-position district table supports regional corroboration. The second position is an ASCII letter and the last four are decimal digits, including leading zeroes within the numeric part. The parser folds ASCII case to the compact uppercase postal spelling. A syntactically valid mukim, village or office combination can be unallocated. Historical allocation and changed village names remain unchecked.

**Generation.** The Saba subset retains BR and delivery ending 26. One draw from 0 through 99, padded to two positions, fills the synthetic village field. The domain includes assigned and unassigned combinations.
