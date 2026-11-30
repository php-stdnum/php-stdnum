# Belarus

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Belarusian passport numbers: ordinary lexical envelope](#by-passport-provenance)
- [Belarusian postal index](#by-postcode-provenance)
- [Belarusian Учетный номер плательщика](#by-unp-provenance)

<a id="by-passport-provenance"></a>

## Belarusian passport numbers: ordinary lexical envelope

`by.passport` · `Stdnum\BY\Passport`

**PARTIAL**, **FORMAT_ONLY** envelope:
`by.passport` / `Stdnum\BY\Passport` accepts exactly `[A-Z]{2}[0-9]{7}`.
Length is nine ASCII characters: two uppercase Latin letters followed by seven
ASCII decimal digits. Every significant zero is retained. Input is exact; there
is no trimming, separator removal, case conversion or Unicode folding.

The current biometric ordinary-passport description directly sources two Latin
letters and seven Arabic digits. Exact uppercase ASCII representation and its
broad allocation envelope are **CORROBORATED** (`by-passport-lexical-envelope`),
not a complete issuer allocation grammar. The independently qualified
**LEXICAL_ONLY** Faker chooses fixed `AA` plus seven decimal draws. `AA` is a
construction choice, not a claim about an allocated ordinary series.

**Sources, source identity and generation limits.**

No holder dataset, live existence
request, invalid-document lookup or passport submission was used.

1. **2021 biometric ordinary citizen passport — SOURCED construction.**
   [Council of Ministers Resolution 297 of 31 May 2021, Annex 4](https://etalonline.by/document/?regnum=c22100297)
   was actually acquired from the National Centre of Legislation and Legal
   Information's official Etalon service: 697,701 HTML bytes. Annex 4 names
   “биометрического паспорта гражданина Республики Беларусь”. Paragraph 1
   describes its serial using “двух букв «ХХ» латинского алфавита и семи
   арабских цифр”. The rule concerns the passport-book serial perforated
   through its pages; paragraph 4 separately labels Passport No, Identification
   No and Authority code on the data page. No domestic identification-number
   algorithm or ID-card rule is imported. The actual Annex 4 data-page image
   was acquired and visually read; it is an unpersonalized blank, not an
   invented positive specimen.

The generic quoted XX notation is not enforced as a compulsory prefix.
   Annex 5 describes diplomatic documents separately, Annex 6 service
   documents, and Annexes 7/8 other travel documents. Their class-specific
   descriptions never prove a complete ordinary prefix allocation. Neither
   `XX`, a specimen prefix nor a historical region list is made compulsory.

2. **Current generation context — SOURCED, independently read.**
   [PRADO BLR-AO-03001](https://www.consilium.europa.eu/prado/en/BLR-AO-03001/index.html)
   identifies the ordinary citizen passport first issued 1 September 2021.
   Its ordinary category and booklet construction independently distinguish
   this international document from a domestic identity card. Its text was
   read; direct raw image acquisition returned HTTP 403. No unseen PRADO
   specimen number is claimed. `03001` is a model-version code, not a national
   number. The Resolution's Annex 1 ID card is a separate document and does
   not source this passport contract.

3. **Historical non-biometric representation — SOURCED width/position,
   incomplete period and alphabet qualification.** The Eurasian Economic
   Commission's [official passport description](https://eec.eaeunion.org/upload/medialibrary/19c/docs_rb.pdf)
   was acquired as a 392,694-byte, five-page PDF. It identifies the citizen
   document for use outside Belarus. Paragraph 9 expressly describes a
   seven-digit passport-blank number preceded by a two-letter series and
   says that the passport number is duplicated on the data page. This
   corroborates the LL7 construction independently of the 2021 biometric
   description, rather than transferring a domestic ID-card rule.

The file's internal creation metadata is 15 April 2019; that is not a law's
   effective date. The downloaded description does not itself identify the
   exact approving act/period or fully enumerate the letter alphabet. Its
   paper booklet and back-cover data page are distinct from the 2021 model.
   [PRADO BLR-AO-02001](https://www.consilium.europa.eu/prado/en/BLR-AO-02001/index.html)
   separately records an ordinary model first issued 15 May 2006, but this
   does not establish an exact complete legal-period bridge to every number
   issued in that model. Older matching values can parse; comprehensive
   1993/1996/2006 history, exceptional families and allocations remain
   unqualified. No country-wide historical prefix list is enforced.

4. **Independent receiving-authority corroboration — CORROBORATED.** The
   [U.S. Department of State's Belarus civil-document page](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Belarus.html),
   inspected as web-tool text, independently distinguishes the foreign-travel
   biometric passport from the domestic ID card and the older national
   passport. Its passport section describes a two-letter/seven-number serial
   perforated through pages 1–32, and its older-model section separately
   describes the first-16-page perforation. Direct HTML download returned
   HTTP 403; no original-byte acquisition is claimed. This is corroborating
   document guidance, not the issuing law or an exhaustive allocation rule.

5. **Exact ASCII representation — CORROBORATED.** The two Latin letters and
   seven Arabic digits define the implemented uppercase ASCII envelope.
   The acquired rules do not enumerate every allocated prefix, series
   exclusion, zero prohibition or final-digit arithmetic. The broad A–Z
   envelope deliberately admits syntactically matching strings that may be
   unallocated or belong to another class; no document class can be inferred
   from parsing. Lowercase, Cyrillic lookalikes, non-ASCII numerals and
   separators remain outside this bounded representation. These lexical
   refusals do not establish universal false-negative freedom.

**Independent vectors and Faker.**

The independent Python builder constructs **240 vectors**:
123 positive and 117 negative synthetic representation probes. They cover all
26 letters in each leading position, every decimal digit in each tail position,
zeros, class-looking prefixes, width boundaries, misplaced letters/numbers,
case, Unicode, separators, empty input and the 128/129 input bound. They are
not issued holders or newly invented official specimens. The unpersonalized
Annex 4 does not supply a holder number.

The Faker independently chooses `AA` and seven local Mulberry32 decimal draws.
Its 32 signed/boundary seed anchors were authored without importing PHP
validation or generation; seed 42 is `AA6486152`. Seeded generation preserves
the global MT state; null seed uses the established single global seed draw.
The optional clock is ignored. This is a lexical construction subset only;
there is no allocated-prefix, nonassignment, uniqueness or document assurance.

**Residual exposure, MRZ and privacy.**

**UNSOURCED residual (`by-passport-allocation-history`):** complete current and
historical series/allocation/class rules and any national control remain
unqualified after the bounded official legal, EEC and PRADO search above.
This is not a claim that no further rule exists. The accepted domain contains
6,760,000,000 strings; unallocated series, all-zero tails and class-overlapping
shapes can be accepted. Other genuine historical/exceptional representations
can be refused. No national checksum is asserted or enforced. The ICAO MRZ
check digit following a document number remains outside the nine-character
contract and is not a national check digit.

String conversion and JSON return canonical text. Select the masked format for display. The number is separate from TD3.

There is no public personal existence oracle or issued-population reality test
here, an explicit open risk for rejecting rules. No zero-false-negative claim
is made. Parsing and generation establish no authenticity, issuance, assignment,
nonassignment, uniqueness, holder identity, status, expiry or travel eligibility.
Complete historical, class and allocation coverage remains open.

<a id="by-postcode-provenance"></a>

## Belarusian postal index

`by.postcode` · `Stdnum\BY\Postcode`

`by.postcode` covers the Belarusian postal index. The UPU names the “Postcode” and specifies “6 digits to the left of the locality name”. Its coding diagram distinguishes region and office positions. Examples include Minsk 220005 and 220068, Soligorsk 223709 and the rural office 222612. The national tax ministry gives 220030 and 220010 in its domestic contact addresses. Six contiguous ASCII positions are **SOURCED**. The comma after the code in some addresses separates it from the locality. [UPU Belarus](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/blrEn.pdf) · [Ministry of Taxes and Duties, Minsk addresses](https://nalog.gov.by/inspectorates/imns-minsk/)

The validator accepts the lexical field without a closed regional directory, postal district allocation, historic reassignment or assertions about a particular street. **Generation** uses one uniform draw from 220000 through 220099 in the observed Minsk series. Actual assignment and deliverability remain unchecked.

<a id="by-unp-provenance"></a>

## Belarusian Учетный номер плательщика

`by.unp` · `Stdnum\BY\Unp`

**PARTIAL, format-only validation.** The Ministry of Taxes and Duties assigns a single taxpayer account number across taxes, fees and customs duties. The 2026 registration instruction says “Плательщику присваивается УНП при постановке на учет в налоговом органе.” The tax authority distinguishes registration of a private individual from registration as an individual entrepreneur. The social protection fund has its own registration system. [MNS resolution 5 of 29 January 2026, assignment instruction §§1–7][source-1], [MNS international registration documentation](https://nalog.gov.by/international/legal/)

- **Width and alphabet.** **SOURCED.** The official CIS tax administration profile for Belarus identifies the individual field as “УНП физического лица” and describes “1-2 - большие латинские буквы, 3-9 - цифры”. It separately specifies nine decimal digits for legal persons and individual entrepreneurs. MNS instructs individual property taxpayers to enter uppercase Latin letters without spaces. Accept these two complete forms in uppercase ASCII and preserve all nine positions. Cyrillic lookalikes, mixed two-character prefixes and separators fail. The Ministry's own institutional number on its site and its instructional example file witness the numeric spelling. [CIS tax identification profiles, Belarus](https://340fzreport.nalog.ru/html/sites/www.340fzreport.nalog.ru/doc/sng_tin1802.pdf), [MNS payment guide, step 6](https://nalog.gov.by/actual/Unified-property-payment-2024/unified-property-payment-2024/), [MNS reporting specification and example, resolution 9 of 26 February 2026](https://nalog.gov.by/organizations/presentation_information_marketplaces/o-predstavlenii-svedeniy-belorusskimi-marketpleysami/).

- **Control digit.** **SOURCED historically**, **UNSOURCED** across periods (`by-unp-control`). Resolution 127/2003 §§14–15 forms a weighted sum of positions 1–8 using 29, 23, 19, 17, 13, 7, 5 and 3. Remainder modulo 11 is the control. Remainder 10 advances the sequence until a usable number is found. For the individual profile the historical first letters A/B/C/E/H/K/M represent 10/11/12/14/17/20/22, and second letters A/B/C/E/H/K/M/O/P/T represent 0–9. Resolution 96/2010 repealed 127/2003. Resolution 5/2026 replaced 96/2010 and describes registration and validity without restating that equation. The 2026 filing schema gives the nine-character field and its fictional numeric example has terminal 9 where the historical calculation gives 3. An instructional example establishes presentation only. A bare number gives no assignment date. Wrong controls can pass. [Official historical instrument and repeal record](https://etalonline.by/document/?regnum=w20410603), [text of the Ministry's historical instruction, §§13–15](https://news-newsby-org.narod.ru/doc-razn/pos09/postn09764/index.htm), [96/2010 repeal record](https://etalonline.by/document/?regnum=w21123249), [current instrument][source-1].

- **Regional and serial allocation.** **UNSOURCED** across periods (`by-unp-series`). The historical series tables apply to their period. The newer Ministry registration rules and CIS class descriptions do not supply an exhaustive current allocation table or bridge the class rules across generations. Unknown region letters or codes, all-zero bodies and unallocated serials can pass. The two-letter form has the personal tax facet. The numeric form retains the company and person facets because it covers both entities and individual entrepreneurs. [CIS profile](https://340fzreport.nalog.ru/html/sites/www.340fzreport.nalog.ru/doc/sng_tin1802.pdf), [MNS resolution 5/2026][source-1].

The positive fixtures include the authorities' two field illustrations. No private taxpayer lookup or individual existence check was performed. The all-period control and missing personal reality test remain open. String conversion and JSON return canonical text. Select the masked format for display.

The native Faker uses the **historical numeric Minsk city series**. Appendix 4, headed “ДИАПАЗОНЫ СЕРИЙ УЧЕТНОГО НОМЕРА ПЛАТЕЛЬЩИКА”, places the eight-digit interval 10000000–18999999 under organisations and individual entrepreneurs. The first digit belongs to that body. One draw selects a body. If its §15 remainder is ten, moving its units up by one (down from nine) yields a representable residue without leaving the same decade. Append the decimal remainder as position nine. This exercises the repealed rule locally without dating an input or establishing assignment. [MNS Resolution 127/2003, Appendix 4, Minsk city row](https://news-newsby-org.narod.ru/doc-razn/pos09/postn09764/page3.htm)

[source-1]: https://etalonline.by/document/?regnum=w22644647
