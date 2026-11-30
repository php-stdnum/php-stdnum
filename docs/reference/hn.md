# Honduras

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="hn-postcode-source-conflict"></a>

## Honduran postcode by period

`hn.codigo_postal` · `Stdnum\HN\CodigoPostal`

**Accepted, PARTIAL / FORMAT_ONLY.** `hn.codigo_postal` covers the five-digit Honduran postal field witnessed in 2025. The UPU's *General Addressing Issues*, printed pp. 5 and 10, gives length 5 and the row “Honduras | 99999 | N” in the country postal-code formats table. The Secretaría de Infraestructura y Transporte uses “Código Postal: 11101” for its Comayagüela address and its consultant's Tegucigalpa address in contract SIT-SUP-2221-BCIE-02-2025 (PDF p. 40). This independently establishes domestic use of the numerical field. The UPU 2026.1 volume list records Honduran postcode dataset B, revision 2022.4, with 466 locality records. That catalog date does not date the nationwide changeover. [UPU formats and lengths](https://www.upu.int/getmedia/d3a74ae8-f1f2-4c1a-ac1d-e2ef7e992159/General-Addressing-Issues) · [Honduran ministry contract](https://datosabiertos.oncae.gob.hn/cpc/upload2/7.%20VISTO%20BUENO%20SIT-SUP-2221-BCIE-02-2025_compressed.pdf) · [UPU database release](https://www.upu.int/getmedia/65700349-c819-4401-a04b-a3bad4b221bb/updatedDocumentsPostCodeEn)

**Representation and generation.** Accept five contiguous ASCII digits, retaining leading zeros. Raw and separated presentation are identical. Neither postcode membership, department position, historical allocation nor deliverability follows from this lexical rule. The native Faker returns the ministry's documented example `11101`. Explicit seeds leave global MT unchanged. Omitted and null seeds consume one global seed draw. The clock has no effect.

**Historical limitation.** The May 2004 UPU/HONDUCOR sheet calls its field “Postcode” and specifies two letters and four digits. It identifies the department, office category and delivery point, using `CM1102` for Las Lajas. HONDUCOR's 2018 transparency material advertises a lookup without exposing its formation or effective dates. The numeric selector excludes that documented earlier field. Reopen historical coverage only on a dated operator instruction or route table establishing assignment periods, continued use or coexistence. Further routine research is deferred. [May 2004 country sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/hndEn.pdf) · [HONDUCOR lookup notice](https://portalunico.iaip.gob.hn/ver_archivo/MzYyMzA0)
