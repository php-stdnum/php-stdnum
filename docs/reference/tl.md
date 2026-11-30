# Timor-Leste

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="tl-codigo-postal-provenance"></a>

## Timor-Leste postal code

`tl.codigo_postal` · `Stdnum\TL\CodigoPostal`

**Accepted with a bounded field or deployment period.** `tl.codigo_postal` identifies the postal routing field of the named administration. The August 2026 UPU profile for Correios de Timor-Leste defines “Postcode” as “2 letters ‘TL’ and 5 digits”. The operator gives its central office as TL10001 and lists TL10901 for a government building and TL42000 in Ainaro. Box 113 is printed separately. The operator’s own portal identifies its headquarters at Quintal Qui’ik, Díli. UNCTAD’s earlier assessment reported the lack of a comprehensive postal code system. These dated observations support the published CTL field at named destinations. They cannot establish that every municipality uses it. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/tlsEn.pdf) · [Correios de Timor-Leste](https://correios.gov.tl/) · [UNCTAD, earlier deployment assessment](https://unctad.org/system/files/official-document/dtlecde2024d4_en.pdf)

**SOURCED.** TL followed by five ASCII digits. Canonical prefix is uppercase. Covers the August 2026 Correios routing profile. The extent of domestic rollout and house-level assignment remains unverified. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 0 through 99 using the template `TL100%02d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
