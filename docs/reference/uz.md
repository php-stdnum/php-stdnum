# Uzbekistan

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="uz-postcode-provenance"></a>

## Uzbek postal index

`uz.postcode` · `Stdnum\UZ\Postcode`

Order 238-мх of 26 December 2022, registered as 3414 on 13 January 2023, approves the “Почтовые индексы Республики Узбекистан”. Appendix table 1 states “Почтовые индексы территориальных филиалов почтовой связи состоят из шести цифр”. It specifies 100XXX for Tashkent city and prefixes 11 through 23 for the regional branches, including Karakalpakstan. The tail is three office digits in the city. Outside it, two district and two office digits follow the regional pair. Subsequent tables include 100123 and 140101, both also illustrated by the UPU. **SOURCED** for six ASCII digits and the branch envelopes. [Ministry for Development of Information Technologies and Communications, approved postal indices, table 1](https://lex.uz/ru/docs/6350526?otherlang=4) · [UPU country sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/uzbEn.pdf)

**Contract and limits.** `uz.postcode` preserves six contiguous digits and supplies region-table corroboration. The recipient address line can append a comma after the code. It leaves all district and office allocations unchecked. Values outside the published table are rejected within the period covered by the order. Earlier systems are unqualified. The lexical Faker draws 110000–239999, covering the regional envelopes; Tashkent city remains parseable.

<a id="uz-passport-provenance"></a>

## Uzbekistan passport numbers: historical international-book representation

`uz.passport` · `Stdnum\UZ\Passport`

Coverage is **PARTIAL**, **FORMAT_ONLY**:
`uz.passport` / `Stdnum\UZ\Passport` accepts exactly `[A-Z]{2}[0-9]{7}`.
This is a **CORROBORATED historical 2011-book lexical envelope**: two uppercase
ASCII Latin letters followed by seven ASCII decimal digits, nine characters
in total. Significant and all-zero bodies are preserved. Input is bare and
exact, with no whitespace removal, padding, case conversion or Unicode repair.

This does not qualify the complete 2019 burgundy international passport, later
generations or every historical series. A matching later document can parse,
but the parser cannot establish its generation or class. No mandatory FA/F
series, national checksum or PINFL rule is invented.

The independently qualified **LEXICAL_ONLY** Faker fixes `AA` and constructs
seven decimal digits using seven local portable-PRNG draws. It is a historical
lexical subset, not an issuer allocation generator or current-document claim.

**Sources, identity and generation boundaries.**

No personal lookup, document
submission, invalid-document corpus or holder dataset was used.

1. **Historical national-book representation — CORROBORATED, actual official
   publication inspected.** The Central Election Commission's
   [2023 Russian referendum manual, page 161](https://saylov.uz/storage/books-for-election/1.KITOBLAR/2023/toplam/toplam-rus.pdf)
   reproduces a fictional 2011-model passport illustration under Appendix 1 to
   the rules for referendum precincts at overseas representations. It labels
   **“СЕРИЯ И НОМЕР ПАСПОРТА (2 БУКВЫ 7 ЦИФР)”** and separately labels the
   fourteen-digit personal identification number. The field is explicitly
   **“PASPORT RAQAMI / PASSPORT No.”**, displaying **AA 0000001**. The example
   has type P, country UZB, placeholder names XXX/XXXX and illustrative issue
   date 3 August 2012. It is a fictional passport illustration, not a real
   holder record, identity-card rule or the following MRZ control.

The actual 256-page PDF was acquired, page 161 rendered and visually read.
   It is 26,674,673 bytes, SHA-256
   `7a0ff69115bd037197e971c66df871bd965bc79117e7ff1880c012634bf2e26a`.
   It is image-based; the rendered field, zeros, alphabet and explicit width
   label were read directly. The displayed blank between series and serial is
   presentation; this API's exact compact representation omits it. The manual
   is a state receiving/electoral publication, not the passport issuing body's
   complete production specification. Its width/position evidence and specimen
   therefore grade **CORROBORATED** under [Authority and scope](../development/architecture.md#authority-and-scope).

2. **Historical international use — SOURCED context, independent identity
   bridge.** Uzbekistan's [fifth report to the UN Human Rights Committee,
   CCPR/C/UZB/5](https://docstore.ohchr.org/SelfServices/FilesHandler.ashx?enc=n%2BPDXuJYWYEsmS6%2BE9jTF9R0RoLa46Vo%2F568cQUArnylTi%2BfhUXYx%2Fn9d6Ko1fFIkmQaqwCmS5G9YS7UeEST%2Fw%3D%3D),
   paragraphs 259–260, distinguishes the international passport introduced
   1 January 2019 from the 2011 biometric design. Paragraph 260 says “valid
   biometric passports of the 2011 design may be used to travel” and records
   the transitional period until 1 January 2021, with separate visa/sticker
   conditions. This establishes that the historical book was used for foreign
   travel; the fact that it also served domestic identification does not make
   it solely an internal passport. This historical description is not a
   present travel-eligibility rule.

3. **Independent ordinary-model corroboration — CORROBORATED.**
   [PRADO UZB-AO-02001](https://www.consilium.europa.eu/prado/en/UZB-AO-02001/index.html)
   names the PASPORT/PASSPORT ordinary national booklet, first issued
   1 November 2011, with a green cover. Its model code and dates are not number
   characters. The PRADO description was read; no unacquired image is used as
   additional lexical or allocation evidence. It independently corroborates
   the illustrated generation's ordinary passport identity, not an exhaustive
   series catalogue.

4. **ASCII lexical corroboration — CORROBORATED technical witness.** The
   [original toolkit document-identifier documentation](https://toolkit.akhatmirzo.uz/en/docs/v0.4/core/identifiers)
   names Uzbek passport/ID-card series and states **“2 Latin letters + 7
   digits”**. It separately refuses Cyrillic lookalikes and describes uppercase
   formatting. This is a technical-library witness, not an issuing authority;
   its cleanup/lowercase acceptance is not copied into this strict-input API.
   Its combined passport/ID-card scope cannot qualify the current international
   book. Together with the named historical passport illustration, it
   corroborates uppercase ASCII representation, not assigned prefixes. No
   toolkit code is copied, linked, vendored or required.

5. **2019 and later international books investigated separately — current
   formation remains unqualified.** The primary
   [Presidential Resolution PQ-4079 of 26 December 2018](https://lex.uz/docs/-4162591)
   introduces the foreign-travel biometric passport from 1 January 2019. Its
   regulation, paragraphs 9–10, identifies an English-personalized document
   and a series/number field, separately from machine-readable holder data.
   [Cabinet Resolution 49 of 30 January 2020](https://lex.uz/docs/4719876),
   paragraphs 11–13, likewise distinguishes the foreign-travel document's
   series/number, personal data and chip data. The obtained texts do not
   establish its exact full prefix alphabet, allocations or constructive
   generation rule. The [U.S. Department of State document description](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Uzbekistan.html)
   independently distinguishes the burgundy 48-page international book from
   domestic identity cards and the older combined passport. A foreign-travel
   example beginning FA cannot establish that prefix as compulsory or source
   a complete F-family allocation rule. The historical green-book width is
   not silently transferred to current documents.

**Per-rule grades and independent vectors.**

The two-letter/seven-digit historical width and positions, uppercase ASCII
representation and preservation of significant zeros are **CORROBORATED**
(`uz-passport-historical-lexical-envelope`). The witnesses are the state CEC
publication/specimen, independent PRADO model description and technical
documentation; the CEC label and its own illustration count as one lineage.
The UN report separately sources historical foreign-travel context. No common
python-stdnum/stdnum-js lineage is claimed as independent authority.

The independently defined Faker fixes the illustrated AA prefix and draws seven
decimals from 0..9. Seed 42 is **AA6486152**. Its 10,000,000 lexical possibilities
come from the specified seven-decimal representation, without a reserved,
unallocated or currently issued-domain claim. Explicit seeds retain local RNG
state; a null seed uses the established single global seed draw; the clock is
ignored. The Faker does not claim every accepted prefix is generated.

**Residual costs, MRZ, privacy and reality gap.**

**UNSOURCED residual (`uz-passport-allocation-history`):** exact current
2019/later issuing grammar and allocations, all older non-biometric series,
special classes, excluded series, serial restrictions and any national control
remain unqualified after the bounded legal/issuer/PRADO search above. This is
not a claim that further rules were never published. The lexical parser
deliberately accepts 6,760,000,000 strings, including unallocated series,
all-zero serials and shapes also used by ID cards or other classes. Such
acceptances do not identify a document. Genuine different-generation or
exceptional representations may be refused; false-negative freedom is not
claimed. Neither PINFL arithmetic nor adjacent MRZ controls are imported.

No personal issued-population existence oracle or reality test was obtained;
the missing reality test remains an explicit open risk for rejecting rules.
Public fictional specimens establish field identity and bounded representation,
not assignment or population completeness. Parsing/generation proves no
issuance, authenticity, assignment, nonassignment, uniqueness, holder identity,
status, expiry or travel eligibility.

String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence.
TD3 continues to process full MRZ lines independently.
