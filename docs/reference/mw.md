# Malawi

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="mw-postcode-provenance"></a>

## Malawian postcode

`mw.postcode` · `Stdnum\MW\Postcode`

`mw.postcode` identifies the area postcode assigned under the national addressing system. MACRA’s General Notice No. 37, *Malawi Postcodes 2019*, labels the nationwide field “POSTCODE” and gives the regional pointers 1 Northern, 2 Central and 3 Southern. Examples include 101100 for Chitipa Boma and 312225 for Chichiri. The UPU specifies “The postcode has six digits before the locality”. MACRA uses 312225 in its own address. Its project material distinguishes the completed pilot and developed postcodes from ongoing property-level rollout. [Official Gazette, 10 May 2019, pp. 169–177](https://archive.gazettes.africa/archive/mw/2019/mw-government-gazette-dated-2019-05-10-no-19.pdf) · [UPU, January 2021](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/mwiEn.pdf) · [MACRA, postcodes](https://macra.mw/post-codes/) · [MACRA, National Addressing System overview, sections 8–10](https://macra.mw/download/39/postal-projects/252841/nas-overview.pdf)

**SOURCED.** Six contiguous ASCII digits. The region pointer 1–3 supplies regional corroboration. Within it, the two district digits and three area digits retain zeros. District, city, township and traditional-authority assignments can change. The parser checks no allocation list, physical street sign, building number, private bag or P.O. box.

**Generation.** One inclusive draw in the published 101100–101109 Chitipa block produces six-digit text. These synthetic outputs can coincide with actual postcodes. They imply no address or delivery guarantee.
