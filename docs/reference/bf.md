# Burkina Faso

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="bf-code-postal-provenance"></a>

## Burkinabè postal code

`bf.code_postal` · `Stdnum\BF\CodePostal`

`bf.code_postal` is La Poste Burkina Faso's routing field. The operator labels its service “Code postal” and places “Code postal de l’agence/ centre détenteur de la BP” on the locality line of a box address. The box number has its own line. The operator offers a commune lookup and prints 10000 in its own Ouagadougou address. Its diagram uses 11000 to explain the administrative and delivery components. [La Poste Burkina Faso](https://laposte.bf/code-postal/) · [Operator's coding diagram](https://laposte.bf/wp-content/uploads/2023/08/laposte_img_structureCP-1.png)

**SOURCED.** The December 2021 UPU country sheet identifies the field as “Postcode” and specifies “5 digits to the left of the locality name”. The home, organisation, poste restante and box examples use 10010, 10000, 70000 and 91001. Accept five contiguous ASCII digits and retain all five in both canonical text and printed presentation. Province, locality and office assignment remain unchecked, including for strings beginning with zero. The later UPU mailing-requirement table does not withdraw the operator's domestic field. Syntax alone supplies no detection corroboration. [UPU, Burkina Faso](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/bfaEn.pdf) · [UPU international mailing requirements](https://www.upu.int/getmedia/d3a74ae8-f1f2-4c1a-ac1d-e2ef7e992159/General-Addressing-Issues)

**Generation.** One inclusive draw from 10000 through 10099 keeps the observed Ouagadougou prefix. The clock has no effect. Synthetic outputs can coincide with assigned codes. Delivery and address matching require separate operator evidence.
