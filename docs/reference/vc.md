# Saint Vincent and the Grenadines

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="vc-passport-qualification"></a>

## Saint Vincent and the Grenadines ordinary passport number

**BLOCKED for validation and generation.** The issuer’s application and a bank’s receiving instructions give conflicting indications of field capacity. Neither identifies an allocated ordinary series.

**SOURCED for identity, classes and generations.** Saint Vincent and the Grenadines reported issuing CARICOM passports around August 2005. Its Immigration Unit dates electronic passports to 4 March 2014 and distinguishes ordinary blue, official green and diplomatic burgundy books. The ordinary document is issued to the general public. In 2008 the Toronto consulate independently confirmed to Canada’s Immigration and Refugee Board that the passport number differs from the national identity card number. [Report to the UN Security Council, S/2009/617](https://documents.un.org/doc/undoc/gen/n09/635/46/pdf/n0963546.pdf), [Immigration Unit, Passport Information](https://security.gov.vc/security/index.php?Itemid=107&catid=11&id=55&option=com_content&view=article), [Canadian IRB, VCT102825.E](https://irb-cisr.gc.ca/en/country-information/rir/Pages/index.aspx?doc=451862).

**SOURCED for the administrative fields only.** The adult Form A has separate official-use fields labelled “APPLICATION NO.” and “PASSPORT NUMBER”. The latter is blank and drawn with nine spaces. A form’s capacity establishes neither a printed field width nor a mandatory character class. Danske Bank lists two letters and eight digits in its Saint Vincent and the Grenadines row. This is a ten-position receiving mask without a documented family or link to either ordinary edition. [Issuer’s adult Form A, p. 1](https://security.gov.vc/security/images/stories/Immigration/adult_passport_form_a.pdf), [Danske Bank, p. 9](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED for an enforceable ordinary profile.** A labelled printed example with independent evidence for the same series and its variable positions is still needed. There is no basis here to merge booklet, application, MRZ or ID card rules into the standalone field, or to enforce a prefix, width, leading-zero rule, case fold, separator or national checksum. The bank mask could accept fabricated numbers and reject genuine passports. No productive lexical subset or independent boundary fixtures were qualified. No live record was queried.

**Open questions**

**SOURCE_BLOCKED.** The ordinary application has nine positions. The ten-character Danske template labels the jurisdiction without explicitly naming a passport field in its row. The October 2026 gazette concerns diplomatic, official and service exchanges. It does not describe ordinary serial formation. [2026 Gazette 48](https://legal.gov.vc/legal/images/PDF/2026Gazettes/Gazette%20No.%2048%202026.pdf) · [Danske identifier list](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf)

Both JavaScript pins accept the cleaned field matching `[A-Z]{2}[0-9]{8}`. The unchanged specs exercise RA and AB positives. It cites Danske, US reciprocity and Wikipedia. None links the bank template to a specific ordinary issue. No test identifies a class or issuing generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/vc/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/vc/passport.spec.ts) · [Normalization, checksum and Python coverage](../development/research.md#comparing-implementations)

**Open evidence question.** Obtain an ordinary biodata field and matching variable positions for the earlier or electronic generation. Validation and native generation remain blocked.

<a id="vc-postcode-provenance"></a>

## Saint Vincent and the Grenadines postcode

`vc.postcode` · `Stdnum\VC\Postcode`

`vc.postcode` identifies the postal routing field of the named administration. The May 2021 UPU “Postcode” profile calls the value “6 digits starting with VC”. Its diagram distinguishes the VC letters from the region and office positions. The national Postal Corporation publishes real delivery codes across four region tables, including VC0100 for Kingstown boxes, VC0120 for general delivery and VC0400 for Port Elizabeth. Both national and international examples retain the letters and leading zero. The country profile and the operator’s segmented regional coverage establish the field and width together. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/vctEn.pdf) · [Saint Vincent and the Grenadines Postal Corporation, Post Codes](https://svgpost.gov.vc/svgpost/index.php/about-us/post-codes)

**SOURCED.** VC immediately followed by four ASCII digits. Canonical prefix is uppercase. Counter, box and limited home delivery share this field. A prefix match verifies no individual delivery office. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 0 through 99 using the template `VC01%02d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
