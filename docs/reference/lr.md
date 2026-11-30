# Liberia

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="lr-postcode-provenance"></a>

## Liberian postcode

`lr.postcode` · `Stdnum\LR\Postcode`

**Accepted with a bounded field or deployment period.** `lr.postcode` identifies the postal routing field of the named administration. The August 2017 UPU profile calls the field “Postcode” and specifies “4 digits to the left of the locality name”. It prints 4000 Buchanan and 1000 Monrovia 40. The Ministry of Posts and Telecommunications still used 1000 Monrovia, 10 on its January 2025 procurement letter and identified its National Digital and Postal Address System in the same procurement plan. The trailing office number changes independently of the four-digit routing field. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/lbrEn.pdf) · [Ministry’s 2025 letter](https://ppcc.gov.lr/sites/default/files/documents/MOPT%202025APP%20Approval.pdf)

**SOURCED.** Four ASCII digits. Conventional locality code. The following Monrovia delivery-office number and the national digital address have separate fields. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 1000 through 1099 using the template `%04d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
