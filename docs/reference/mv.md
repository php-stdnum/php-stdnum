# Maldives

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="mv-postcode-provenance"></a>

## Maldivian postcode

`mv.postcode` · `Stdnum\MV\Postcode`

`mv.postcode` identifies the island or capital routing field. Under “Postcode type and position” the UPU Maldives sheet specifies “5 digits to the right of the locality name.” Its September 2004 tables give two-digit atoll prefixes such as 01 and 09, Malé 20XXX, Villingili 21XXX, Hulhule 22000 and Hulhumale 23000. Maldives Post’s own address on the sheet is 20026. An Ukulhas council document identifies its “Post Code” as 09030 and the official gazette prints “Postal code 23000” for Hulhumalé Hospital. [UPU Maldives](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/mdvEn.pdf) · [Ukulhas Council, meeting minutes](https://ukulhas.gov.mv/downloadables/uafKjsKkwp.pdf) · [Gazette tender TENDER/HMH/2022/024](https://www.gazette.gov.mv/iulaan/print/202888)

**SOURCED.** Five contiguous ASCII digits. Leading zeros are significant. The dated table assigns both Malé and an atoll a 20 prefix. The current authoritative examples corroborate the field, but do not establish present exclusivity of the old allocation lists. The parser accepts unassigned atoll/zone combinations and performs no locality matching.

**Generation.** One inclusive draw in 09000–09099 preserves the leading zero and the first three positions of the council example. Generation does not promise an assigned island or street.
