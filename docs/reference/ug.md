# Uganda

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ug-passport-qualification"></a>

## Ugandan ordinary passport number

`ug.passport` · `Stdnum\UG\Passport`

**PARTIAL / FORMAT_ONLY.** `ug.passport` accepts uppercase A and eight contiguous ASCII digits in the 2018 ordinary East African ePassport series. Leading zeros are significant. Its LEXICAL_ONLY Faker fixes A and draws eight digits.

- **Issuer and physical number.** **SOURCED for identity.** The Uganda Citizenship and Immigration Control Act, §§39–41, provides for the passport control officer and distinguishes passport types. The Passport Regulations 2004 distinguish ordinary, official, diplomatic and East African passports. Regulation 10(1)(b) requires a “perforated serial number”. The First Schedule separately requests a previous passport number and labels a form serial. Neither fixes the visual passport number's alphabet or length. [Act](https://www.ngobureau.go.ug/sites/default/files/laws_regulations/2020/12/The%20Uganda%20Citizenship%20and%20Immigration%20Act.pdf), [regulations](https://www.immigration.go.ug/sites/default/files/2021-06/Passport-Regulations-2004.pdf), [Directorate, ordinary passport](https://www.immigration.go.ug/passports/ordinary-passport).

- **2003 ordinary book.** **SOURCED for the model and visible field.** PRADO dates UGA-AO-01001 to 1 January 2003. Its biodata illustration labels the type PC and the country UGA. “PASSPORT No / N° DE PASSEPORT” begins with B and decimal characters. The remaining characters are obscured in the printed field and MRZ. That redaction prevents a count of the serial digits. [Ordinary model](https://www.consilium.europa.eu/prado/en/UGA-AO-01001/index.html), [redacted biodata page](https://wayback.archive-it.org/all/20190330060437/https://www.consilium.europa.eu/prado/images/118595.JPG).

- **2018 and 2023 electronic books.** **SOURCED for generations.** PRADO dates UGA-AO-03001 to 17 December 2018. Its ordinary biodata thumbnail is marked SPECIMEN but is too small to read the complete number reliably. The government records a March 2023 polycarbonate replacement for the paper-based electronic passport. The Directorate's April 2022 changeover permitted a holder abroad to use the earlier MRP to return to Uganda. Those were travel-use rules. [PRADO 2018](https://www.consilium.europa.eu/prado/en/UGA-AO-03001/index.html), [biodata thumbnail](https://wayback.archive-it.org/all/20191008225045/https://www.consilium.europa.eu/prado/images/315482_thumb.jpg), [Directorate transition notice](https://immigration.go.ug/ugandans-returning-home-come-back-old-passports), [government, 2023 change](https://development.finance.go.ug/knowledge-centre-reports/government-uganda-unveils-polycarbonate-electronic-passports).

- **Receiving templates.** **SOURCED for the receiving field only.** Danske Bank's “Uganda Passport Number” lists `X9999999`, `XX999999` and `X99999999`. It specifies neither issuing dates nor classes. Both one-letter templates can match the visible start of the 2003 number. Adopting either decimal width, all three layouts, or B as an exclusive prefix would assume an unverified issuing rule. [Danske Bank, p. 11](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**CORROBORATED for the 2018 A family.** ID06 reproduces the corresponding ordinary specimen at readable resolution. Its January 2019 issue, printed “Passport No.” field with A followed by eight digits, separate national ID/card-access fields and separate MRZ digit are visible. The PRADO 2018 specimen thumbnail independently matches the design and sample subject. The same illustration in two publications is one visual witness. The separate Danske receiving template `X99999999` supplies eight decimal positions. The specimen identifies A within that template. [ID06 v10.2, p. 62](https://www.id06.se/wp-content/uploads/2022/06/Referenslista-av-Pass-och-Nationella-ID-som-kan-skannas-for-ID06-2.0-kort-ver.10.2.pdf#page=62) · [Danske, p. 11](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf#page=11)

Both JavaScript pins accept one letter/seven digits, two letters/six digits and one letter/eight digits after cleanup. They cite Danske, IDAnalyzer and Wikipedia. Their two positive tests use B/seven and DA/six. Neither tests the eight-digit family or identifies a class or date. Four negatives and one formatting case exercise canonical strings. PHP retains the independently matched 2018 A series. [Pinned implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/ug/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/ug/passport.spec.ts) · [Normalization, checksum and Python comparison](../development/research.md#comparing-implementations)

No national checksum, official population lookup, complete series allocation or guarantee of issuance qualified. The generator can produce unassigned strings. Reopen the 2003 B and 2023 polycarbonate books only when their printed fields can be matched to independent variable-position evidence.

<a id="ug-postcode-provenance"></a>

## Ugandan postcode

`ug.postcode` · `Stdnum\UG\Postcode`

`ug.postcode` identifies the national postal-routing field. Uganda’s National Postcode and Addressing System Policy §2.6.2 specifies a “five digit numerical Postcode” and numbers its zones “from 1 to 8”. The Ministry’s December 2018 special-code tables span all eight zones and assign Parliament 10001. The UPU January 2026 country profile gives 22321 for a rural and 12331 for an organizational address. The FY2024/25 finance ministry monitoring report records slow rollout and updates in the Eastern and Northern regions. [UPU, January 2026](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/ugaEn.pdf) · [Ministry of ICT, national policy §2.6.2](https://ict.go.ug/public/site/documents/National-Postcode-and-Addressing-System-Policy.pdf) · [Ministry of ICT, special postcodes](https://ict.go.ug/site/documents/SPECIAL-POSTCODES-FINAL.pdf) · [Ministry of Finance, FY2024/25 monitoring](https://www.finance.go.ug/sites/default/files/reports/Digital%20Transformation%20Annual%20Monitoring%20FY2024-25%20Report.pdf)

**SOURCED** for the following structural domain. Five contiguous ASCII digits, with zone 1 through 8 in the first position. Canonical text preserves every position. Five-position grammar and the zone are source-backed. The policy’s descriptions overlap at position three, so lower administrative positions are not individually enforced. Deployment and house-level coverage vary. The parser cannot establish that a location has received a code.

**Generation.** Generate 10000–10034 within the Ministry’s published Kampala special-code table. One inclusive seeded draw is independent of the clock. A generated value can coincide with an assigned code. Assignment, address matching and deliverability are unchecked.
