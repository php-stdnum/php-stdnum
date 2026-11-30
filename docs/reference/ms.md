# Montserrat

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ms-postcode-provenance"></a>

## Montserrat postcode

`ms.postcode` · `Stdnum\MS\Postcode`

`ms.postcode` identifies the postal routing field of the named administration. The government’s postal guide names the Montserrat postcode and describes “four digits” preceded by MSR. It lists MSR1110 for GPO letter boxes and MSR1350 for Salem. The June 2026 UPU profile and Montserrat Postal Service headquarters address corroborate this prefix and width. The four positions distinguish parish, district, office and distribution area or box range. The operator’s active list corroborates use. Future allocations can change. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/msrEn.pdf) · [Government postcode guide](https://www.gov.ms/wp-content/uploads/2014/02/Postal-Code-Guide-pamphlet.pdf) · [Montserrat Postal Service](https://www.gov.ms/government/ministries/ministry-of-finance-economic-management/montserrat-postal-service/)

**SOURCED.** MSR immediately followed by four ASCII digits. Canonical prefix is uppercase. Distribution areas and office-box ranges share the same structural form. Current active zones do not close the lexical domain. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 0 through 99 using the template `MSR11%02d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
