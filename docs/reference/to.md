# Tonga

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="to-passport-qualification"></a>

## Tongan ordinary passport number

**BLOCKED.** The published issuance evidence identifies numbered Tongan passports and separately identifies ordinary passport stock. It leaves the ordinary class of the numbered examples uncertain. The Registry has no `to.passport` validator or Faker.

**SOURCED for authority and classes.** Tonga's Ministry of Foreign Affairs, Immigration Department issues regular, official and diplomatic passports. The US reciprocity schedule identifies the dark green regular book, its five- or ten-year validity and handwritten extensions on page four. The Passport Act separately addresses certificates of identity and protected-person documents. Regulation 3 and the scheduled forms distinguish applying for a passport and extending an existing passport. A field for the previous passport number does not specify its alphabet or width. [Passport Act](https://ago.gov.to/cms/images/LEGISLATION/PRINCIPAL/1964/1964-0010/PassportAct_3.pdf), [Passport Regulations](https://ago.gov.to/cms/images/LEGISLATION/SUBORDINATE/2508/2508-0001/PassportRegulations_2.pdf), [US reciprocity schedule, Passports & Other Travel Documents](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Tonga.html).

**SOURCED for individual observations, UNSOURCED for an ordinary series.** In CV 23/21 the Supreme Court identifies “two blank Tongan ordinary passports” in paragraphs 20 and 24. It gives neither serial there. Pages 15–17 reproduce material describing different completed books issued in 2011 and 2013 with an uppercase R and six digits. The applications' purported previous numbers, including B-prefixed claims disputed by the immigration register, are distinct from those completed books. The numbered passages say “Tongan passport” and do not classify those books as ordinary. Danske Bank independently gives `X999999` for “Tonga Passport Number” on page 11, without an ordinary-class assignment. Register entries and a bank width cannot identify which classes share a prefix. [Supreme Court of Tonga, CV 23/21, pp. 8 and 15–17](https://ago.gov.to/cms/judgements/supreme-court-civil/category/188-cv-2021.html?download=2294:lord-tuivakano-v-1-police-commissioner-2-attorney-general-3-kingdom-of-tonga-cv-23-21-tosc-28-oct-2021-whitten-qc-cj-judgement), [receiving formats, p. 11](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**Current limitation.** The September 2025 agreement with IOM finances an electronic machine-readable passport system. It supplies no printed ordinary-number specification or allocation date. A class-labelled issued field with independent width evidence, or an issuer specification distinguishing the ordinary serial from application, manufacturing and MRZ fields, would allow reconsideration. Significant zeros, case, separators, a national checksum and a constructive Faker subset remain unqualified. No holder lookup or passport-number fixture was needed. [Japan and IOM, eMRP grant](https://www.ton.emb-japan.go.jp/files/100910603.pdf).

**Open questions**

**SOURCE_BLOCKED.** The government application records an earlier passport number separately from the class requested. The court describes R-prefixed completed books and separately describes ordinary stock. It leaves the link between those two observations unresolved. [Government application](https://www.gov.to/wp-content/uploads/2025/01/Passport-English-version-2.pdf)

Both JavaScript pins accept the cleaned field matching `[0-9]{6}`. The unchanged specs exercise two numeric positives including leading zeros. The module labels the construction a guess and cites the Passport Regulations, US reciprocity and Wikipedia. The application documents no numeric-only requirement. No test identifies a class or issuing generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/to/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/to/passport.spec.ts) · [Normalization, checksum and Python coverage](../development/research.md#comparing-implementations)

**Open evidence question.** Obtain a class link for the R-series court observations and independent positional support, or the numbering specification for ordinary stock. Validation and native generation remain blocked.
