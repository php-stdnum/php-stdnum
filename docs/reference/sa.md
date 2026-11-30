# Saudi Arabia

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Saudi citizen National Identity Number](#sa-national-id-provenance)
- [Saudi ordinary passport numbering](#sa-passport-qualification)
- [Saudi postal code](#sa-postal-code-provenance)

<a id="sa-national-id-provenance"></a>

## Saudi citizen National Identity Number

`sa.national_id` · `Stdnum\SA\NationalId`

**PARTIAL.** The Saudi Central Bank identifies the Ministry of Interior computer number assigned at birth as “the number of his/her national ID”. This contract covers the citizen number. Appendix C separately identifies Iqama for foreign residents, visitors including GCC citizens, pilgrims and legal entities. The suffix of an establishment reference can identify its owner in particular contexts. Such use does not change the issuing identity. [SAMA, Rules for Bank Accounts, chapter VI, appendix C][source-1]

- **Alphabet, length and prefix.** **SOURCED.** In the citizen-specific section, the national eHealth specification says “The Citizen ID has to be 10 digits, numeric, and the first digit must be 1.” The compact ASCII representation preserves all remaining digits. Other initial digits, grouped input and other numeral scripts fail. The specification identifies the border ID separately with first digit 3 or 5. A ten-digit visa field alone cannot identify the kind of number a caller supplied. [Saudi Health Council, IS0001 §8.2–8.6][source-2], [SAMA appendix C][source-1].

- **Serial.** **SOURCED.** SAMA gives positions 2–9 the inclusive range 00000000 through 99999999. No narrower issue range is enforced. Serial zeros are significant. This permits syntactically possible, unallocated numbers. [SAMA appendix C, item 2][source-1].

- **Control.** **SOURCED** for the decimal verification digit at position 10, derived from the preceding nine digits. SAMA refers programmers to the Ministry's National Information Center for the formula. IS0001 explicitly includes the national ID and describes an alternating transformation, including decimal digit sums for doubled digits. Its original PDF ends on printed page 42 after summing those contributions. The terminal comparison is missing. **UNSOURCED** for the complete control equation across the citizen series. The parser accepts all ten terminal digits. This leaves check-digit transcription errors undetected. [SAMA appendix C, item 3][source-1], [Saudi Health Council, IS0001, pp. 41–42][source-2].

**Generation, history and reality.** The eight-digit serial domain alone leaves the final digit undetermined. Synthetic tests cover serial boundaries, every terminal and other computer-number prefixes. Neither source specifies historical exceptions for citizen numbers or establishes completeness for earlier records. A personal existence check was unavailable within scope. Issuance, current citizenship and possession of a valid identification document remain unknown. String conversion and JSON return canonical text. Select the masked format for display.

**Native generation.**

Saudi citizen prefix 1 with eight serial digits and an opaque final decimal control. After 1 draw 0–99999999 padded to eight places, then 0–9. The library samples the full serial and independently chooses the verifier. Foreign-resident and border IDs are outside this subset. [Synthetic fixture policy and collision limits](../development/architecture.md#deterministic-generation-and-time)

<a id="sa-passport-qualification"></a>

## Saudi ordinary passport numbering

`sa.passport` · `Stdnum\SA\Passport`

**PARTIAL / FORMAT_ONLY.** `sa.passport` accepts uppercase G or H and six consecutive ASCII digits on the historical green ordinary books evidenced in 2006 and 2008. Its native LEXICAL_ONLY Faker fixes G and draws six digits. Leading zeros are significant.

**Issuing authority, period and field.**

- **Statutory scope, SOURCED.** The Travel Documents Law, Royal Decree M/24
  of 28 August 2000, art. 1, distinguishes the ordinary passport and passage
  ticket administered by Interior and Saudi representations from the diplomatic
  and special passports issued by Foreign Affairs. The Executive Regulations
  prescribe the document descriptions. [Bureau of Experts, Travel Documents Law](https://laws.boe.gov.sa/BoeLaws/Laws/LawDetails/e29f08fa-d53e-4944-b22b-a9a700f17fd9/1)
- **Historical field, CORROBORATED as field identity.** Interior Decision
  7/وز of 23 Ramadan 1422 AH, art. 3(2), describes personalised data on film
  attached to the inside front cover. It lists both “رقم الجواز” (passport
  number) and “رقم بطاقة الأحوال المدنية” (civil status card number). Art. 3(3)
  separately describes the order authorising issuance. The historical text
  was reviewed in a legal reproduction. None of these field labels gives a
  series alphabet or width. [Historical regulation, art. 3](https://alqanoni.com/ar/sa:ministerial_decision:7-وز-١٤٢٢-٠٩-٢٣:ar)
- **Electronic generation, SOURCED context.** PRADO's SAU-AO-02001 identifies
  an ordinary passport for Saudi nationals, with 1 January 2021 as its
  first-issue entry. It labels the biodata-card and inner-page features
  “Numbering”. The Ministry of Media's timeline records the public launch of
  the ePassport in 2022. Those dates describe different observations. Neither
  establishes a series transition. PRADO's 2002 special and 2003 diplomatic
  entries describe separate classes. Direct PRADO retrieval returned HTTP
  403; the model text was available, and no specimen image was used to infer
  a national rule. [PRADO 02001](https://www.consilium.europa.eu/prado/en/SAU-AO-02001/index.html),
  [PRADO country index](https://www.consilium.europa.eu/prado/en/prado-documents/sau/all/docs-all.html),
  [Saudi Passport Timeline, 30 September 2023](https://saudipedia.com/en/saudi-passport-timeline)
- **Current regulation, SOURCED for the instrument and CORROBORATED for field
  identity.** Interior Decision 4203 of 26 Ramadan 1447 AH, published in
  *Umm al-Qura* 5151 on 30 March 2026, replaces the 1422 AH regulation and
  amendments. Art. 2(1) says “صفحة المعلومات والصور الشخصية تتضمن رقم الجواز”
  (the information and photographs page includes the passport number). The
  electronic symbol, 48-page book and fields are described without giving
  the national number's syntax in that provision. The official catalogue
  supplied the authority, document number and replacement record through
  indexed text. Its full text could not be retrieved there. The clause was
  read in a separately hosted reproduction of the gazette text.
  [National Center for Archives and Records](https://ncar.gov.sa/document-details/eyJpdiI6IkdEVDBYVENkaW1IRWhOMUh5cUlwR1E9PSIsInZhbHVlIjoiS3dHUjA4bDFFVDJxallWNFZZQWNrQT09IiwibWFjIjoiNGY5ODZhZDhmODg2YWY4MzZjZTdhM2QwMGI5ZjUyYzNjOWQxYWM2MTM2ZDcyMjI0MjI0ODQ4OTc0NzZkMTQzYSIsInRhZyI6IiJ9),
  [gazette text, art. 2](https://qanoniah.com/File/BJmxzW4K1LGA0BbnvwQd5pNgk-Implementing-Regulation-of-the-Travel-Document-Law)

**Other candidate rules and costs.**

- **Any Latin letter and six decimal positions, or a second letter position.** **UNSOURCED for ordinary issuance**. The Directorate's application names the old and newly issued passport numbers, the separate national ID and authorisation reference. The fields give no allocation rule. The government issuance service describes applying through Absher. [Directorate form](https://www.moi.gov.sa/wps/wcm/connect/991daa0042a728b3bc5bbcf19888f4e7/passports%2Bform.pdf?MOD=AJPERES), [government service](https://my.gov.sa/en/services/112093).

- **Six or seven alphanumeric characters, including lowercase.** Fortinet versions 8.5.0 and 8.7.1 publish different detector lengths and position constraints. **SOURCED for each detector only**. They share one vendor lineage and supply no Saudi generation boundary or constructive rule. [8.5.0 reference](https://fortinetweb.s3.amazonaws.com/docs.fortinet.com/v2/attachments/1954c5c4-a8f9-11f0-a43a-72af6d868cc2/FortiDLP_OOB_Policy_Assets_Reference_Guide_v8.5.0.pdf), [8.7.1 reference](https://fortinetweb.s3.amazonaws.com/docs.fortinet.com/v2/attachments/e26ee3da-f6b3-11f0-8b43-d2943efe5b2f/FortiDLP_OOB_Policy_Assets_Reference_Guide.pdf).

- **Up to twelve characters or a national ID/iqama check.** Saudi eHealth §8.6 limits its receiving field to twelve characters. KPDQ-015 explicitly concerns visitors' or pilgrims' passports issued abroad. The separate citizen, iqama, border and visa identifiers have their own domains. **UNSOURCED for the Saudi passport number**. [Saudi eHealth specification, KPDQ-015 and appendix B][source-2].

- **Exclusive country-wide prefixes, disallowed leading zeros and national check digits.** **UNSOURCED**. The labels, booklet markings, document model and MRZ do not establish these rules. Electronic and other historical series remain unqualified.

**Historical G and H series.**

Two separately filed Companies House attachments reproduce different Saudi biodata pages on page 4. On each, the green ordinary document title is “PASSPORT” (جواز سفر), the type is P, country code SAU, and the issuing office is Riyadh. The distinct printed “Passport No.” fields show G and six digits on the 2006 issue and H and six digits on the 2008 issue. The MRZ pads its document field and then adds a check character. It does not add a digit to the printed number. Both attachments come from one company’s UK filing history. Companies House authenticates neither the Saudi copy nor its holder. The retained extracts contain only field/class metadata and the original digests. [2006 book, p. 4](https://find-and-update.company-information.service.gov.uk/company/04140620/filing-history/MzAxNTY2NDk0MmFkaXF6a2N4/document#page=4) · [2008 book, p. 4](https://find-and-update.company-information.service.gov.uk/company/04140620/filing-history/MzAxNTY2MzYwOWFkaXF6a2N4/document#page=4)

Danske independently identifies its receiving field as “Saudi Arabian Passport Number” and gives `X999999`. Its X placeholder does not specify an issuing prefix. Together the regulation’s field identity, two dated documents and the independent six-decimal receiving rule **CORROBORATE** the bounded G/H series. The bank mask does not license arbitrary initials for this historical contract. [Danske, p. 9](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf#page=9)

Neither JavaScript version nor either Python tree implements a national Saudi passport module or tests its classes. No national checksum or live authenticity/issuance oracle qualified. Accepted values can be unissued and legitimate other series can fail. Reopen the 2021/2022 electronic book or other prefixes only with independently corroborated printed serial positions for that class and edition. [Normalization, checksum and Python comparison](../development/research.md#comparing-implementations)

<a id="sa-postal-code-provenance"></a>

## Saudi postal code

`sa.postal_code` · `Stdnum\SA\PostalCode`

`sa.postal_code` represents Saudi Post | SPL’s الرمز البريدي. SPL calls the National Address component “Postal Code” and describes it as “5 numbers”. The UPU country sheet distinguishes home delivery from P.O. box delivery and specifies “5 digits above the locality name in both systems”. It gives 12643 for Saudi Post and 21454 for a P.O. box delivery. SPL’s worked example includes 13337 for the postcode, 8118 for the secondary number and 2929 for the building. **SOURCED** for five contiguous decimal positions and the separation of these fields. The raw value and separated presentation are both the five digits. [SPL, National Address components](https://splonline.com.sa/en/national-address-1/) · [SPL, domestic worked example](https://narg.address.gov.sa/en/door-step/) · [UPU Saudi Arabia sheet, pp. 1–2](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/sauEn.pdf)

**Generation and limits.** Home-delivery digits successively identify region, sector, branch, section and block. The P.O. box diagram instead groups the digits as a postal zone and delivery point. Imposing domestic home-region allocations on both schemes could exclude box codes. Validation checks their common lexical field. The native Faker draws once from 10000–89999, an intentional subset with an initial digit from 1 through 8. It neither selects a delivery system nor verifies allocation. The four-digit secondary number, four-digit building number, box number and four-letter/four-digit short address are separate inputs. A combined postcode and secondary number is rejected. [UPU Saudi Arabia sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/sauEn.pdf) · [SPL, National Address components](https://splonline.com.sa/en/national-address-1/)

[source-1]: https://rulebook.sama.gov.sa/en/entiresection/2420
[source-2]: https://nhic.gov.sa/standards/Admin-Patient-Identification/IS0001-Saudi-eHealth-Core-IS-for-Patient-Demographic-Query-v1.0.pdf
