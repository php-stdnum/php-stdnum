# Comoros

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="km-code-postal-provenance"></a>

## Comorian postal code

`km.code_postal` · `Stdnum\KM\CodePostal`

`km.code_postal` identifies Poste Comores' locality routing field. On 24 August 2026 Jersey Post Global Logistics published the designated operator's notification that its postcode system had been “developed and implemented to identify each locality”. The notice gives 99347 for Coulée, Moroni, with and without a P.O. box. Its five positions comprise two country digits, one island digit and two locality digits, printed together before the locality. The July 2002 UPU box example predates this system. [Jersey Post Global Logistics, Comoros service notice](https://p.jpgl.com/) · [Earlier UPU sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/comEn.pdf)

**SOURCED.** The ministry's “Annuaire des codes postaux” states “Les deux premiers chiffres sont toujours 99 (Comores).” It assigns the third digit 0 to Mwali, 1–2 to Ndzuani and 3–6 to Ngazidja. Its directory includes 99000, 99100, 99209, 99347 and 99557. Accept five contiguous ASCII digits satisfying `99[0-6][0-9]{2}`. Preserve institutional codes including 99000–99010, 99100–99120 and 99300–99340. The island allocation supplies `RegionTable` corroboration as in cv.codigo_postal. The final two digits need no locality lookup. This structural rule accepts unassigned values and covers the three islands documented by the ministry. [Ministry of Posts, official directory and island allocations](https://mptent.technopole-km.com/tutelles?slug=la-poste-comores) · [Island corroboration precedent](cv.md#cv-codigo-postal-provenance)

**Generation.** One inclusive draw from 99000 through 99699 covers the published structural domain, including institutional ranges. The clock has no effect. Generation neither assigns a locality nor establishes delivery to an address.
