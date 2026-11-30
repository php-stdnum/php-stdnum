# Eswatini

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="sz-postcode-provenance"></a>

## Eswatini postcode

`sz.postcode` · `Stdnum\SZ\Postcode`

`sz.postcode` identifies the postal routing field of the named administration. The August 2018 UPU profile for Eswatini names the “Postcode” and specifies “1 letter and 3 digits”. Its diagram assigns the letter to the region. Eswatini Post publishes four regional tables with H100 Mbabane, M202 Matsapha, L300 Siteki and S400 Nhlangano. This identifies the post-rename system independently of the former country name. The observed progression of office numbers does not establish an additional region-dependent digit rule. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/swzEn.pdf) · [Eswatini Post, regional postcodes](https://www.eswatinipost.co.sz/postcode.php)

**SOURCED.** One regional letter H, L, M or S and three ASCII digits. Canonical letters are uppercase. The four postal regions are checked. No region-to-office allocation is inferred. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 100 through 125 using the template `H%03d`. Generates a subset of the Hhohho office form. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
