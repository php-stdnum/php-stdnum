# Iran

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ir-passport-provenance"></a>

## Iranian ordinary passport numbers

`ir.passport` · `Stdnum\IR\Passport`

**PARTIAL / FORMAT_ONLY, 24 November 2026.** `ir.passport` accepts the Latin
passport number on the ordinary C/S-series book introduced in October 2014.
Its nine ASCII positions are one uppercase letter and eight decimal digits
(`[A-Z][0-9]{8}`). Leading zeros are significant.

**Field and generation.**

Iran’s Interests Section in Washington distinguishes the original passport,
national ID card, civil-status booklet and Mikhak application receipt in its
renewal instructions. Its Form 461 labels “Passport Number” separately from
the place/date of issue. Neither form prescribes character positions. The
Danish National ID Centre’s December 2023 report attributes domestic ordinary
issuance to the Immigration and Passport Police in its March 2022 interview
with Iran’s Ministry of Foreign Affairs. Consular missions also issue ordinary
passports. The investigation included the national laws database entry for the
Passport Law. Its public landing page did not expose a numbering rule.
[Consular requirements](https://static.daftar.org/docs/lib/file/Forms/Form001.pdf),
[Form 461, field 9](https://uapi.daftar.org/portal/find/DownloadById?id=f422dc51-c31d-4c42-a9a8-7934a30d385a),
[Passport Law entry](https://qavanin.ir/Law/TreeText/?IDS=16273662675935571067),
[Danish National ID Centre, pp. 1–3](https://fln.dk/media/3qlncd2e/iran1072.pdf).

- **2007 and earlier.** PRADO identifies ordinary IRN-AO-03001 as a 40-page book
  first issued in 2007 and explicitly leaves the exact date unknown. Its entry
  gives no positional rule. The Danish report’s 2002 version-B illustration
  bears a 2007 issue date and a shorter, D-prefixed visual field. The illustrated
  MRZ begins PD, so it cannot qualify an ordinary series. Neither it nor the
  producer's A/B design labels support a historical parser.
  [PRADO 2007](https://www.consilium.europa.eu/prado/en/IRN-AO-03001/index.html).
- **2014 C/S series.** PRADO gives 1 October 2014 for IRN-AO-04001. The
  Norwegian government’s Landinfo report of 5 January 2021 distinguishes the
  passport number from the national ID number in §4.1. “The passport number
  follows the individual passport” and the number has “one Latin letter
  followed by eight digits.” Its immediate source is the Norwegian National
  ID Centre’s login-restricted *Pass. S-serien* (10 January 2019). The
  public PRADO specimen, reproduced as figure 2 in the Danish report, provides
  a separate observation of the Latin “Passport No.”, uppercase S, eight ASCII
  digits and leading zeros. Its Persian rendering omits the Latin letter.
  The additional MRZ check digit belongs to TD3. The Danish reproduction and
  PRADO image count as one specimen.
  [Landinfo, pp. 26–27 and bibliography](https://landinfo.no/wp-content/uploads/2021/01/Iran-Passports-ID-and-civil-status-documnents-05012021.pdf),
  [PRADO 2014](https://www.consilium.europa.eu/prado/en/IRN-AO-04001/index.html).
- **Later designs.** The PRADO ordinary register reviewed on 19 October 2026
  lists the 2007 and 2014 entries. Its inventory does not establish that every
  subsequent issuance uses this format. Diplomatic, service, special-purpose
  and other documents remain outside scope.
  [PRADO ordinary register](https://www.consilium.europa.eu/prado/en/prado-documents/irn/a/o/docs-per-type.html).

**Rule grades and costs.**

- **Printed field and issuing class.** **SOURCED** by the ordinary specimen and Iranian consular material.

- **Nine positions, letter then eight decimal digits, uppercase ASCII and zero retention.** **CORROBORATED** by Landinfo’s explicit rule and the independent ordinary specimen. No mandatory letter or serial floor is established.

- **Allocated letters, serial ranges and national control.** **UNSOURCED**. The envelope admits 2.6 billion strings including unused series and zero suffixes. Membership cannot identify a passport class. Older books, the Persian rendering and future redesigns may fall outside it.

- **Faker.** **CORROBORATED / LEXICAL_ONLY**. The documented section and S-prefixed specimen support S plus eight independent decimal draws. S is a constructive choice. C and S also occur as competing names for the book design and are not an allocation table.

There is no personal issued-population reality test. Neither surface establishes
issuance, assignment, nonassignment, authenticity, uniqueness, holder identity,
status, expiry or travel eligibility. The constructor cannot recover lost leading
zeros or verify an MRZ.

<a id="ir-postcode-provenance"></a>

## Iranian postcode

`ir.postcode` · `Stdnum\IR\Postcode`

`ir.postcode` covers the Iranian postal-routing field. The Iran S42 mapping identifies the postal field as “Kode posti” (کدپستی), separately from the premise and delivery-service identifiers. The UPU’s urban and rural addressing sheet specifies “10 digits below the locality name.” It omits that field on P.O. box and poste restante mail. The Statistical Centre’s 2006 census manual distinguished a full ten-position residential postcode from a five-position historical fallback. Ahlul Bayt International University publishes 1815163111 on its English contact page and ۱۸۱۵۱۶۳۱۱۱ in the corresponding Persian field. [UPU Iranian addressing sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/irnEn.pdf) · [Iran S42 national elements and samples](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/s42/irnEn.pdf) · [Statistical Centre of Iran, 2006 enumerator guide, item 5](https://international.ipums.org/international/resources/enum_materials_pdf/enum_instruct_ir2006a.pdf) · [Ahlul Bayt International University, English](https://abu.ac.ir/en/Contact-Us/) · [University, Persian](https://abu.ac.ir/%d8%aa%d9%85%d8%a7%d8%b3-%d8%a8%d8%a7-%d9%85%d8%a7/)

**Scope.** SOURCED for ten contiguous decimal positions. Accept a single script, either ASCII or Persian digits U+06F0–U+06F9, and normalize to ASCII. The S42 samples also contain ASCII postcode text in Persian addresses. The five routing positions and five further identification positions do not establish a printed separator. The parser preserves all zeros, including initial zeros in constructed inputs. The cited postal sources give no exclusion for 0 or 2 in particular positions or ban on repeated digits. Such inputs can pass without an allocated prefix. Mixed scripts, other numeral sets and the former five-position field are outside the qualified presentation. No inference is made about a national identity number, house number, P.O. box identifier or GNAF address match.

**Generation.** 1631710000–1631719999, retaining the first six digits of the Post Company’s office postcode. The generator uses a single inclusive uniform draw and ignores the clock. Generated text can coincide with an assigned postcode. Assignment, address matching and deliverability remain unchecked.
