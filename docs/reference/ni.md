# Nicaragua

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ni-codigo-postal-provenance"></a>

## Nicaraguan postal code

`ni.codigo_postal` · `Stdnum\NI\CodigoPostal`

`ni.codigo_postal` identifies the national postal-routing field. Correos de Nicaragua defines the domestic Código Postal as “5 (cinco) Dígitos Numéricos”. Its directory distinguishes municipal master codes such as 16700 from neighbourhood entries. The UPU identifies this same postcode by its five positions and shows 12005 and 11147 for different Managua neighbourhoods. [UPU, May 2014](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/nicEn.pdf) · [Correos de Nicaragua, structure](https://www.correos.gob.ni/codigo-postal/) · [Correos de Nicaragua, domestic directory](https://www.correos.gob.ni/postalcode/postalcodes.php)

**SOURCED** for the following structural domain. Five contiguous ASCII digits. Canonical text preserves every position. The first digit identifies a postal region. The interpretation of the remaining digits varies among municipal seats, other municipalities and Managua’s quadrants. Domestic and international line placement does not alter the value. No administrative combination is verified.

**Generation.** Generate 12000–12999, retaining the Managua quadrant prefix shown by the UPU. One inclusive seeded draw is independent of the clock. A generated value can coincide with an assigned code. Assignment, address matching and deliverability are unchecked.
