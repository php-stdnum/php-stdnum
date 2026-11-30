# Guinea-Bissau

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="gw-postcode-source-blocker"></a>

## Guinea-Bissau postcode

`gw.postcode` · `Stdnum\GW\Postcode`

Four contiguous ASCII digits for the Guinea-Bissau locality postcode.

**Generation.** Four ECOWAS office examples, 1000, 5000, 6000 and 9100.

**Accepted, FORMAT_ONLY.** `gw.postcode` is the four-digit routing field used in the postal system administered by the Direcção Geral dos Correios. The March 2005 UPU country sheet names “Postcode” and gives “4 digits to the left of the locality name”, including 1000 BISSAU and the operator's 1011 BISSAU. The UPU format table specifies `9999 N`. Its 2026.1 database lists locality and district postcodes for Guinea-Bissau, last updated in 2004.2. The dataset date alone cannot establish later use. [UPU country sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/gnbEn.pdf) · [UPU format table, printed p. 10](https://www.upu.int/getmedia/d3a74ae8-f1f2-4c1a-ac1d-e2ef7e992159/General-Addressing-Issues) · [UPU 2026.1 dataset volumes and dates](https://www.upu.int/getmedia/65700349-c819-4401-a04b-a3bad4b221bb/updatedDocumentsPostCodeEn) · [UPU designated operators, February 2025](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/statusOfPostalEntities/20250312dPRMAnListOfEntitiesEN.pdf)

**Independent use.** The ECOWAS Digital Observatory labels the branch field “Postcode” and lists 15 offices, including Bissau 1000, Bafatá 5000, Gabú 6000 and Bubaque 9100. The EU delegation publishes its own address with box BP359 followed by 1122 Bissau Cedex. Its July 2024 consular directory also separates the French embassy's box 195 from 1011. The 2020 USPS suspension concerns the US transport link. These independently addressed destinations resolve the earlier blocker. [ECOWAS branch records](https://ecodob.ecowas.int/govt_postal_branches?cid_c1=8) · [EU delegation address](https://www.eeas.europa.eu/guinea-bissau_en?s=102) · [EU consular directory, 10 July 2024](https://www.eeas.europa.eu/delegations/guinea-bissau/prote%C3%A7%C3%A3o-consular-para-os-cidad%C3%A3os-da-ue-na-guin%C3%A9-bissau_pt) · [USPS route notice](https://about.usps.com/newsroom/service-alerts/international/guinea-bissau.htm)

**SOURCED representation.** Four contiguous ASCII digits are canonical, including significant leading zeros. Raw and separated formatting return the same text. Box designators, the locality, whitespace and punctuation are outside the scalar. All 10,000 spellings pass. A match supplies no evidence of a regional prefix, allocation, historical completeness, service at a particular office or delivery to an address. Further services or editions require dated operator formation and assignment evidence.

**Native generation.** Sample once from the four independently listed office examples above in that order. The generation subset is intentionally narrower than the parser. It supplies no assignment, delivery or nonassignment guarantee.
