# Zambia

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="zm-passport-provenance"></a>

## Zambian ordinary passport number

`zm.passport` · `Stdnum\ZM\Passport`

**PARTIAL / FORMAT_ONLY.** `zm.passport` accepts two uppercase ASCII letters
and six ASCII digits. The leading zeros form part of the canonical value.
A **LEXICAL_ONLY** Faker uses the demonstrated ZN series.

**SOURCED for document, authority and period.** The Home Affairs Ministry
identifies the 32-page ordinary passport. Sections 5–6 of the Passports Act
28 of 2016 distinguish a citizen's passport, diplomatic passport and other
travel documents. Section 24 allows regulations on their form. Sections
25–26 repeal the 2003 Act and preserve passports valid at commencement.
In Parliament the minister described the handwritten generation, the
machine-readable book introduced in December 1997 and its 2008 replacement.
PRADO dates the 32-page ordinary ZMB-AO-01001 to 10 August 2008.
[Ministry service](https://www.mohais.gov.zm/?page_id=1610),
[Passports Act](https://www.parliament.gov.zm/sites/default/files/documents/acts/Passport%20Act%20No.%2028%20of%202016%20pmd.pdf),
[ministerial statement, 12 August 2008](https://www.parliament.gov.zm/node/1731),
[ordinary model](https://www.consilium.europa.eu/prado/en/ZMB-AO-01001/index.html).

- **Two uppercase ASCII letters and six ASCII digits, exact width eight.** **CORROBORATED.** Danske Bank's table names “Zambian Passport Number” and specifies `XX999999`. Its notation has no separate legend. The 2008 ordinary sample prints ZN000000 under “Passport No / Passeport N°”. The National Registration Card number, type P and code ZMB are separate. A filler and check digit follow the passport number in the MRZ. The issuer's sample anchors the interpretation of the receiving template. [Bank, p. 12](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf), [PRADO biodata image 199624](https://web.archive.org/web/20190330060743id_/https://www.consilium.europa.eu/prado/images/199624.jpg).

- **Fixed ZN and six decimal draws.** **CORROBORATED** for lexical generation. The ordinary sample supplies the prefix and the receiving specification supplies the six decimal positions. The Faker draws once per decimal, preserving zeros. No allocation interval or reserved number is implied.

- **History, letter allocation and national controls.** **UNSOURCED** for the earlier and later series, an exhaustive prefix list, national checksum, removable separators or other document classes. Parliament's December 2025 announcement covers the online **application and payment** system. It gives no new electronic-book numbering specification. [Ministerial statement, 11 December 2025](https://pbo.parliament.gov.zm/node/12798).

A genuine book outside this form can be refused. Matching text can have an
unallocated prefix, coincide with an issued number, or belong to another
document. No personal-population lookup was available or performed. String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence.
Offline parsing or generation cannot prove issuance, nonassignment, uniqueness,
authenticity, holder identity, expiry or eligibility for travel.

<a id="zm-postcode-qualification"></a>

## Zambian postcode

**SOURCE_BLOCKED.** The January 2013 UPU “Postcode” sheet describes a proposed five-digit system and explicitly says “The actual postcodes have not yet been assigned”. The examples and the contact address including 10101 cannot establish deployment. In November 2013 the Government told the National Assembly that 10101 originated in a ZAMPOST proposal and did not identify a particular location. [UPU, Zambia](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/zmbEn.pdf) · [National Assembly, 6 November 2013](https://www.parliament.gov.zm/node/609)

The 2017 Postal Services (Postcode) Regulations explicitly name the national field and give ZICTA responsibility for allocating and publishing postcodes. The schedule to regulation 3 gives the model as “AA NN NN AA (e.g. CB1012AB)”. It identifies province, district, postcode grid and street. The example illustrates the model. The UPU August 2026 international table still gives Zambia five numeric positions. Its 2026.1 database classifies Zambia at level C (locality names only) and describes the locality records as post office names. Neither publication supplies an independently witnessed allocation under the 2017 model. [Statutory Instrument 4 of 2017, regs. 2–4 and schedule](https://www.zambialaws.com/PDF/Bulletin/Subsidiary-Legislation/2017/004.pdf) · [UPU format table, p. 11](https://www.upu.int/getmedia/d3a74ae8-f1f2-4c1a-ac1d-e2ef7e992159/General-Addressing-Issues) · [UPU database notes, file descriptions p. 66](https://www.upu.int/getmedia/65700349-c819-4401-a04b-a3bad4b221bb/updatedDocumentsPostCodeEn)

Zambia’s April 2025 submission to UNGEGN distinguishes the street naming and house numbering of about 15 Lusaka neighbourhoods from postcode allocation. The national project remained incomplete. ZICTA was seeking an amendment to use wards and separately exploring digital grid addresses. No validator or Faker is qualified. Reopen on a ZICTA allocation list or dated ZAMPOST routing instructions with issued examples and the effective geographic, formation and transition rules. The street pilot, legal model and international format entry alone leave those facts open. Further routine research is deferred until that evidence appears. [Zambia’s UNGEGN submission, pp. 2–4](https://unstats.un.org/unsd/ungegn/sessions/4th_session_2025/documents/GEGN.2_2025_119_CRP119_item4c.pdf) · [ZICTA, economic regulation](https://zicta.zm/services/economic-regulation)
