# Bermuda

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="bm-postal-code-provenance"></a>

## Bermuda postal code

`bm.postal_code` · `Stdnum\BM\PostalCode`

`bm.postal_code` identifies the postal routing field of the named administration. Bermuda Post’s “Postal Codes” guide defines the physical-address form as “2 alpha characters, space and 2 numeric characters” and gives FL 02. For box delivery it publishes HM HX with an alphabetic section. The April 2026 UPU profile gives FL 07 and HM GX and identifies two letters for the delivery office in both forms. The postcode is a Bermuda Post field independent of the UK postcode and the separate box number. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/bmuEn.pdf) · [Bermuda Post Office, Postal Codes](https://www.bermudapost.bm/postal-codes/)

**SOURCED.** Two ASCII letters followed by either two digits or two letters. Accept compact text or one space after the first pair. Canonical letters are uppercase. Street routes end in digits. Box sections end in letters. Actual office, box section and route are unchecked. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 0 through 99 using the template `FL%02d`. Generates street routes under FL. The separate box-section alphabet remains parser-only. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
