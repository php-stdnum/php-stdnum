# Niger

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ne-code-postal-provenance"></a>

## Nigerien postal code

`ne.code_postal` · `Stdnum\NE\CodePostal`

`ne.code_postal` identifies Niger Poste’s routing field. The UPU Niger “Postcode” sheet specifies “4 digits to the left of the locality name.” It distinguishes the region and post office from the separate P.O. box number in the same address. Niger Poste’s current “Code Postal” table assigns 1000 to Agadez, 3004 to Gaya, 7005 to Tanout, 8000 to Niamey-CNTLC and 8001 to Niamey-Plateau. [UPU Niger, March 2005](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/nerEn.pdf) · [Niger Poste, localities and regional offices](https://nigerposte.ne/code-postal/)

**SOURCED.** Four contiguous ASCII digits. The current office list demonstrates active geographical allocations. It does not publish a permanent rejecting rule for unused regional or office digits. The parser can accept unassigned combinations. The older sheet describes box deliveries, which does not make the box number itself a postcode or establish the limits of today’s delivery services.

**Generation.** One inclusive draw in 8000–8099 models the documented Niamey region and office field. A generated value may coincide with an assigned office.
