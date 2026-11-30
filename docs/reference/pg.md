# Papua New Guinea

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="pg-passport-qualification"></a>

## Papua New Guinean ordinary passport number

**BLOCKED.** The 2013 machine-readable C series and earlier B-prefixed passport numbers are documented. The evidence leaves the width and variable positions of the printed number on an identified ordinary edition unresolved. The Registry has no `pg.passport` validator or Faker.

**SOURCED for the document classes and historical observations.** Papua New Guinea's application for a travel document, FA 81 §1, names the “Standard Passport” separately from the official and diplomatic books. Section 11 asks for a previous “Travel Document number” across these classes and gives a blank field. In July 2013 the Chief Immigration Officer identified a new machine-readable C series. The Ombudsman Commission's investigation records two B-prefixed passport numbers issued in May 2012 and one C-prefixed number issued in January 2014, each followed by six digits. The Commission investigated irregular issuance. Its numbered records identify the issuer and the individual documents without assigning an ordinary class or specifying the serial positions for a series. [Embassy, form FA 81 §§1 and 11](https://www.pngembassy.org/PNG_Passport_Application_Form_FA81.pdf), [Chief Immigration Officer's announcement, 9 July 2013](https://www.thenational.com.pg/authority-introduces-%E2%80%98c%E2%80%99-series-passport/), [Ombudsman Commission, final report §§2.31, 2.35 and 2.49](https://s3-eu-west-1.amazonaws.com/downloads.pngiportal.org/documents/OC2018bb_no_annex.pdf).

**UNSOURCED for a rejecting rule or constructive domain.** Danske Bank's “Papua New Guinea Passport Number” field allows 6–11 characters. That range also occurs for other jurisdictions and does not fix the C-series suffix. The pinned JavaScript module calls its eight-digit grammar a guess. Neither supports a width, case or separator policy. The October 2026 ministerial communiqué describes an electronic passport system planned for late 2027, without publishing its numbering. No national checksum, normalization, holder lookup or generation rule is qualified. Reconsider when issuer instructions or independent positional evidence identify the complete printed number on an ordinary generation. The ICAO MRZ field and its check digit supply no national checksum. [Receiving specification, p. 8](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf), [pinned JavaScript source](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/pg/passport.ts), [PNG–Australia ministerial communiqué](https://www.ict.gov.pg/32nd-png-aus-ministerial-forum-joint-communique/).

**Open questions**

**SOURCE_BLOCKED.** FA81 distinguishes ordinary and other application classes. Historical B/C numbers in the Ombudsman record do not identify an ordinary class. The current ICA application page or a projected electronic programme provides no issued numbering rule. [ICA passport applications](https://ica.gov.pg/passport/applying-for-a-png-passport) · [Official ministerial communiqué](https://www.ict.gov.pg/32nd-png-aus-ministerial-forum-joint-communique/)

Both JavaScript pins accept the cleaned field matching `[0-9]{8}`. The unchanged specs exercise two numeric positives including leading zeros. Its source explicitly calls the rule a guess and cites the ICA application service, Wikipedia and PassportIndex. The numeric rule excludes the historical B/C forms. No test identifies a class or issuing generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/pg/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/pg/passport.spec.ts) · [Normalization, checksum and Python coverage](../development/research.md#comparing-implementations)

**Open evidence question.** Obtain a class-specific B/C formation rule or deployed electronic edition evidence. Validation and native generation remain blocked.

<a id="pg-postal-code-provenance"></a>

## Papua New Guinean postal code

`pg.postal_code` · `Stdnum\PG\PostalCode`

`pg.postal_code` identifies Post PNG’s routing code. The UPU Papua New Guinea “Postcode” field is “3 digits to the right of the locality name, before the province abbreviation.” Its operator address separates box 3264 from “BOROKO 111 NCD”. Post PNG’s own “Postal Codes” office table puts office, three-digit code and province in separate columns, including Boroko 111, Parliament House 139, Madang 511 and Lihir 635. [UPU Papua New Guinea, September 2017](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/pngEn.pdf) · [Post PNG office codes](https://postpng-live.prontoavenue.biz/postal-codes)

**SOURCED.** Three contiguous ASCII digits. Neither a full province name nor its abbreviation belongs to canonical text. The directory demonstrates use but does not establish a closed formation rule for the first digit. Unallocated office values can therefore pass.

**Generation.** One inclusive draw in 100–199 models the published National Capital District office examples. Generation does not map a value to a delivery office.
