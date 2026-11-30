# Djibouti

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="dj-code-postal-provenance"></a>

## Djibouti postcode

`dj.code_postal` · `Stdnum\DJ\CodePostal`

`dj.code_postal` identifies the postal routing field of the named administration. The May 2020 UPU “Postcode” profile specifies “5 digits to the left of the locality name”. Its diagram identifies 77 as the country component, followed by the region and two office digits. On the designated operator’s request, the USPS International Mail Manual published ten codes effective for addressing from 27 June 2020. These include 77101 Djibouti, 77201 Arta and 77601 Tadjourah. The table proves deployment outside the capital. Its ten initial assignments do not establish a permanent limit on the remaining digits. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/djiEn.pdf) · [USPS bulletin recording La Poste de Djibouti’s notice](https://about.usps.com/postal-bulletin/2020/pb22558/html/updt_001.htm)

**SOURCED.** Five ASCII digits starting with the country component 77. Delivery-zone and office allocations are unchecked. A P.O. box or three-word geocode is a separate address component. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 1 through 5 using the template `771%02d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
