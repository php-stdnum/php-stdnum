# Kiribati

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ki-postcode-provenance"></a>

## Kiribati postcode

`ki.postcode` · `Stdnum\KI\Postcode`

`ki.postcode` identifies the postal routing field of the named administration. The October 2020 Kiribati Post country profile defines “4 digits to the right of the name of island preceded by the country ISO code KI”. The two pairs identify the island group and island/delivery post office. Bairiki and Betio use KI0107 and KI0108. Butaritari and Christmas Island supply KI0102 and KI0303. The ministry publishes KI0107 as its General Post Office address and describes outer-island agencies. UPU’s office-of-exchange analysis records Kiribati’s 2021 sorting instruction covering the island groups. A sorting table does not guarantee delivery on every listed island. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/kirEn.pdf) · [Kiribati Ministry, current postal service](https://mict.gov.ki/postal) · [UPU office-of-exchange analysis, Kiribati notice](https://www.upu.int/UPU/media/upu/documents/Standards/IMPC-usage-analysis.pdf)

**SOURCED.** KI immediately followed by four ASCII digits. Canonical prefix is uppercase. Island-group and delivery-office routing. Office opening, outer-island coverage and property geocodes are unchecked. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 1 through 18 using the template `KI01%02d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
