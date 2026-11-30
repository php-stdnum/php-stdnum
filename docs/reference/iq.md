# Iraq

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="iq-postcode-provenance"></a>

## Iraqi post office postcode

`iq.postcode` · `Stdnum\IQ\Postcode`

`iq.postcode` qualifies the Iraqi post office postcode field. The Iraqi Postal Service introduced the office-based system on 24 May 2004. Its release calls it the “five-digit Postal Code” and assigns the first position to the region, the second to the province, the third to delivery type and the final two to the office. Al Asmaee has 61002 for street delivery and 61102 for a box. The 1991 and 2003 systems had also attempted to describe an address. [Iraqi Postal Service launch](https://govinfo.library.unt.edu/cpa-iraq/pressreleases/20040524_postal.html)

The UPU labels the same field “Postcode” and specifies “5 digits down of the locality name.” Its province list includes Arbil, Dahouk and Al Sulaymaniah. The Kurdistan Regional Government independently prints 44001 for its ministry in Erbil. [UPU Iraq, March 2005](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/irqEn.pdf) · [Kurdistan Regional Government, postal address](https://archive.gov.krd/mohe/mhe-krg.org/node/305.html)

**SOURCED.** Five contiguous ASCII digits preserve the conventional office routing field. The delivery digit allows all ten digits. The acceptance of unallocated region, province and office combinations includes constructed values such as 00100. The 2004 profile cannot determine earlier schemes or the grammar of later location-specific identifiers. Iraqi Post publishes conventional office codes and a coordinate-linked table with longer values such as 10001AA1. Its June 2025 announcement describes a service for precise locations. The relationship between the office and location identifiers, and an exhaustive regional rollout, remain open. [Office list](https://post.iq/?page=15) · [Geocoded office list](https://post.iq/?page=17) · [Iraqi Post notice](https://post.iq/?article=240)

**Generation.** One uniform draw in 61000–61099 keeps the documented Basrah street-delivery prefix. The office suffix is synthetic and can coincide with an assignment.
