# Lesotho

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ls-postcode-provenance"></a>

## Lesotho postcode

`ls.postcode` · `Stdnum\LS\Postcode`

`ls.postcode` identifies the postal routing field of the named administration. The September 2004 UPU sheet identifies the Lesotho Postal Services “Postcode” as “3 digits to the right of the locality name”. Its own mailing address puts P.O. Box 413 on a separate line from Maseru 100. The Lesotho Communications Authority uses Maseru 100 in the postal address of its 2026–2029 strategic plan. Neither source makes the box rental, district assignment or an initial district digit a lexical condition. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/lsoEn.pdf) · [Communications Authority, strategic plan](https://lca.org.ls/wp-content/uploads/2026/07/STRATEGIC-PLAN-2026-2029.pdf)

**SOURCED.** Three ASCII digits. The locality postcode, box number and any property geocode identify different things. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 100 through 199 using the template `%03d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
