# Saint Lucia

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="lc-passport-qualification"></a>

## Saint Lucia ordinary passport number

**BLOCKED for validation and generation.** The historical Passport Register records several serial shapes. The audit gives neither the document class nor a link to a personalised visual number.

**SOURCED for issuer, classes and generations.** The Immigration Department of the Royal Saint Lucia Police Force issues the passport. The US reciprocity schedule distinguishes blue regular, green official and red diplomatic CARICOM passports and records a separate biodata-page barcode. Saint Lucia introduced its machine-readable system in 2007 and its ePassport in July 2022. The Toronto consulate calls the document number “the passport number” in its old-passport declaration and separately discusses pre-2007 non-machine-readable books. Neither the barcode, application nor National Insurance Corporation registration identifies a passport-number series. [Government announcement of machine-readable issuance](https://archive.stlucia.gov.lc/pr2007/january/saint_lucians_warned_on_passport_misuse_as_new_issuing_system_gets_underway.htm), [ePassport launch](https://homeaffairs.govt.lc/news/government-launches-new-epassport), [US reciprocity schedule, Passports & Other Travel Documents](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/SaintLucia.html), [Toronto consulate instructions, §§6 and 8](https://stluciaconsulate.ca/wp-content/uploads/2021/03/Passport-Application-Guide.pdf).

**SOURCED for individual register entries only.** The Director of Audit’s 2010/11 report, §3.312, tabulates damaged, cancelled books for FY 2005/06 and 2006/07 under “Passport Numbers”. Entries include six decimal positions, some beginning with zero, and R followed by six digits. The auditors could not inspect the 23 missing books. The report does not say whether they were personalised, which classes they belonged to or how their numbers appeared on the identity page. The bank’s 6–11-character instruction leaves both the generation and the prefix unresolved. [Director of Audit, printed pp. 73–74](https://auditstlucia.com/document/download/30), [Danske Bank, p. 9](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED for an enforceable ordinary grammar.** A commercial illustration shows RA and six digits on a later visual field, alongside a separate barcode. Its example cannot establish variable positions or connect the RA family to the audit’s R entries. No independent ordinary-series rule, input separator, case conversion, national checksum or productive lexical subset was qualified. Treating all these spellings as interchangeable would admit unrelated identifiers and could reject genuine books. No holder-level lookup or real-number fixture was used. [Illustrated programme brochure, p. 6](https://respectservices.com/wp-content/files-en/SaintLucia.pdf).

**Open questions**

**SOURCE_BLOCKED.** The Ministry’s 25 July 2022 launch identifies the electronic issue and its security purpose. It supplies no link between its personalised ordinary number and the older auditor’s R-number or all-numeric cancelled stock. [Ministry of Home Affairs launch](https://homeaffairs.govt.lc/news/government-launches-new-epassport)

stdnum-js 1.16.0 accepts the complete cleaned field matching `[A-Z]{1,2}[0-9]{6}`. The module cites the issuing service, a commercial coverage list, OFAC and Wikipedia. Its tests cover A, C and RA initials before six digits. Its generalisation includes uncorroborated two-letter initials and omits the old numeric audit entries of unknown class. The unchanged specs in 1.16.0 and 1.17.5 contain 4 positive and 3 negative validation cases and one formatting case. No fixture identifies an issued class or generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/lc/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/lc/passport.spec.ts) · [Comparison normalization, checksum and Python coverage](travel-and-post.md#national-passport-numbers)

**Reopen on new evidence only.** An ordinary-book register that links assigned R/RA numbers with the applicable series, or an edition-specific specification. Validation and native generation remain blocked.

<a id="lc-postcode-provenance"></a>

## Saint Lucia postcode

`lc.postcode` · `Stdnum\LC\Postcode`

`lc.postcode` identifies the postal routing field of the named administration. The December 2015 Saint Lucia Government Gazette records that “implementation of postcodes for Saint Lucia took effect on 1 December 2015” and identifies postal delivery points. It prints LC04 101 for the General Post Office and LC05 201 for Marchand. The July 2019 UPU “Postcode” diagram identifies the LC country component and groups the following digits 2+3. Its prose prescribes a double space where the domestic gazette prints a single space. Both presentations normalize to the same seven-character value. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/lcaEn.pdf) · [Saint Lucia Government Gazette, pp. 1557–1558](https://npc.govt.lc/files/documents/gazettes/2015/12/Gazette_December_15_2015.pdf)

**SOURCED.** LC and five ASCII digits. After the first two digits accept compact text, one space or two spaces. Print one space. The code identifies the collection or delivery point. Parish, community and residence are unchecked. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 0 through 99 using the template `LC041%02d`. Generates the compact field for a synthetic delivery point under LC04. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
