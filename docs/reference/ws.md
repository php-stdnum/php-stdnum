# Samoa

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ws-passport-provenance"></a>

## Samoan ordinary passport number, historical 2003 series

`ws.passport` · `Stdnum\WS\Passport`

**PARTIAL / FORMAT_ONLY.** `ws.passport` recognises two documented sequences issued by the Independent State of Samoa. The input consists of uppercase T and six ASCII digits with a decimal suffix from 158501 through 171000 inclusive. A **LEXICAL_ONLY** Faker draws from 161001 through 171000, the explicitly numbered redesign.

**SOURCED for the identity.** The Passports Act 2008, sections 2 and 5, distinguishes ordinary, official and diplomatic passports and assigns issue of the Samoan passport to the Minister. Samoa Immigration handles applications in Apia and through overseas offices. Form MPMC300 asks for the most recent document's number, separately from its date of issue. The historical series below belongs to Samoa. American Samoa appears separately in the bank's receiving list. [Passports Act 2008](https://www.ag.gov.ws/wp-content/uploads/2024/02/Passports-Act-2008.pdf), [Samoa Immigration](https://immigration.gov.ws/passports/), [MPMC300](https://www.un.int/samoa/sites/www.un.int/files/Samoa/Documents/new-passport-application-form_2024.pdf).

**CORROBORATED for both numeric intervals, the prefix, width and constructive redesign subset** (`ws-passport-historical-range`). The US Department of State identifies the July redesign as “regular (tourist) passports” and states “The new passport series begins with number T161001 and will end at T171000.” It dates consular issue to 1 July 2003 and issue in Apia to 15 July. It also explicitly identifies T158501–T161000 as a sequence issued in Apia from supplemental Government Printing Office stock. These are passport numbers on issued documents. Number of pages, supplier and personalisation method are separately described. The bank independently names “Western Samoa Passport Number” and specifies `X999999`. The source intervals establish both bounds and intermediate numeric spellings for this historical profile. The Faker constructs only the redesign subset. [State Department, Passports & Other Travel Documents](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Samoa.html), [receiving format, p. 12](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED outside the two sequences.** State prints a further endpoint as `T171-500`. That ambiguous typography supplies neither a third complete interval nor a national separator rule. Its anticipated October machine-readable rollout is a forecast. The current service and application do not establish that later ordinary books retained T or publish their numerical intervals. No leading-zero suffix falls inside the two supported ranges. Case, extra digits, separators and MRZ characters lie outside their published spelling. No national checksum or issuance lookup was qualified. Genuine later or other-series numbers can fail, and a matching spelling alone proves neither assignment nor travel status. String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence.

<a id="ws-postcode-provenance"></a>

## Samoan postcode

`ws.postcode` · `Stdnum\WS\Postcode`

**Accepted with a bounded field or deployment period.** `ws.postcode` identifies the postal routing field of the named administration. The May 2014 UPU sheet identifies Samoa Post’s “Postcode” as “4 digits to the right of the locality preceded by the country code WS”. The diagram names island, district, locality and sub-locality. A June 2015 print of the operator’s village table lists WS1190 for Manono Tai, WS1422 for Aufaga and WS2590 for Fagafau. The 2010 Postal Services Act identifies Samoa Post as the universal operator. The global single-code table’s US route does not identify this issuing administration. Current village-by-village use and delivery availability remain unverified. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/wsmEn.pdf) · [Samoa Post village table, archived print of operator page](https://zirinskystamps.com/Postal%20Rates/Samoa%20Post.pdf) · [Postal Services Act 2010, section 9](https://www.ag.gov.ws/wp-content/uploads/2024/02/Postal-Services-Act-2010.pdf)

**SOURCED.** WS immediately followed by four ASCII digits. Canonical prefix is uppercase. Samoa Post village routing only. The world table’s US route and American Samoa ZIP codes are outside this field. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 0 through 99 using the template `WS11%02d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
