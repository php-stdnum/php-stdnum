# Laos

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="la-passport-provenance"></a>

## Lao ordinary passport, historical P series

`la.passport` · `Stdnum\LA\Passport`

**PARTIAL / FORMAT_ONLY.** `la.passport` covers the machine-readable P series documented on ordinary books dated 2011 and April 2016. The compact form is uppercase P and seven ASCII decimal digits. The printed presentation may include one ASCII space immediately after P. A lexical Faker uses the compact form.

- **Issuer and class.** **SOURCED.** The Lao Ministry of Foreign Affairs, Consular Department, publishes the ordinary application. It records the old passport number and its issue and expiry dates separately from household and identity details. Thai Immigration's examination guide, appendix ข, figure 8, depicts the dark blue citizen passport and identifies its visual number field. Figure 9 separately illustrates a migrant worker's certificate of identity. [Lao Consular Department, ordinary form, p. 1](https://consularlao.gov.la/files/Passport-Ordinary.pdf), [Thai Immigration examination guide, PDF pp. 26–27](https://phrae.immigration.go.th/wp-content/uploads/2024/06/O3-13-แนวทางปฏิบัติในการตรวจสอบคนต่างด้าว.pdf).

- **P followed by seven decimal digits, leading zeros significant.** **CORROBORATED.** Danske Bank's named field “Laos Passport Number” has the mask `X9999999`. An independently published Thai Immigration training slide shows a book issued in April 2016 with “Passport No” on the biodata page, marked P followed by seven digits. The separate type is P, the state LAO and the authority MOFA, LAO PDR. The lower line repeats the compact value followed by filler and a separate MRZ check digit. In the 2011 example the visual number is redacted, but the corresponding MRZ field has P and seven digits including a leading zero. Neither holder's number is reproduced. The bank supplies the positional template and the printed field establishes this particular P family. The allocation of other initials remains unknown. [Receiving mask, p. 6](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf), [Ayutthaya Immigration, slide 37](https://ayutthaya-immigration.police.go.th/ITA/PDF/07/การจัดแผนภารกิจจุดคัดกรอง.pdf), [2011 book, figure 8](https://phrae.immigration.go.th/wp-content/uploads/2024/06/O3-13-แนวทางปฏิบัติในการตรวจสอบคนต่างด้าว.pdf).

- **Single space after P.** **CORROBORATED.** Slide 37 visibly separates the letter from the decimal group. The contiguous machine-readable field and the bank's eight-position template support removing that single presentation space. Lowercase, repeated spaces, hyphens and other insertion points have no independent support.

- **Fix P and draw seven digits.** **CORROBORATED** for a lexical Faker. The observed ordinary field supplies the series and the independent receiving template supplies seven decimal positions. The output preserves every zero. Neither source defines a reserved or unassigned interval.

**SOURCED for the later edition, UNSOURCED for its grammar.** PRADO dates LAO-AO-02001 to 15 January 2016, describes its biodata numbering and places the laser perforation from page 3 through the outside back cover. A date in 2016 by itself cannot assign an individual passport to that design. The archived biodata specimen, dated May 2016, shows type PO and prints PA, a space and seven zeros in the passport-number field. The numbering detail and perforation depict the same all-zero tail. Taiwan's civil-carrier guide, figure 51, reproduces the same specimen with the visual number covered by X characters. The MRZ retains the zeros and adds a separate check digit. These reproductions of one placeholder do not establish the variable positions of an assigned electronic series. [PRADO ordinary record](https://www.consilium.europa.eu/prado/en/LAO-AO-02001/index.html), [PRADO biodata specimen](https://wayback.archive-it.org/all/20190330052621/https://www.consilium.europa.eu/prado/images/284083.jpg), [visual detail](https://wayback.archive-it.org/all/20190330052622/https://www.consilium.europa.eu/prado/images/284089.jpg), [perforation](https://wayback.archive-it.org/all/20190330052626/https://www.consilium.europa.eu/prado/images/284110.jpg), [Taiwan National Immigration Agency, printed p. 52](https://www.immigration.gov.tw/media/55249/immigration-reference-guide-for-civil-carriers.pdf).

**Exposure.** Genuine unqualified designs can fail, and structurally matching numbers may belong to other documents or be unissued. A second initial, six or eight decimal positions, and an appended MRZ control are outside the bounded contract. These are structural negatives, with no claim that an authority rejected those strings. No national check, personal-population oracle or date-to-series cutoff was qualified. String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence. Neither validation nor generation establishes identity, authenticity or travel eligibility.

<a id="la-postcode-provenance"></a>

## Lao postcode

`la.postcode` · `Stdnum\LA\Postcode`

`la.postcode` identifies the national postal-routing field. Article 11 of the Lao Law on Postal Services names the “Post Code” as the location indicator for delivering postal items. The UPU November 2025 country sheet specifies “5 digits to the left of the locality name” and shows 01160 for Xaysetha and 01000 for Lao Post. The domestic Laopedia postal entry identifies five digits and lists the Vientiane 01XXX area and central office range 01000–01006. [UPU, November 2025](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/laoEn.pdf) · [Lao Trade Portal, Law 45/NA, art. 11](https://www.laotradeportal.gov.la/en-gb/site/display/1164) · [Laopedia, postal codes](https://laopedia.gov.la/index.php/ລະຫັດໄປສະນີ)

**SOURCED** for the following structural domain. Five contiguous ASCII digits including significant initial zeros. Canonical text preserves every position. Province, office and village assignments are unchecked. Earlier four-digit international mailing tables are outside the current five-position postal field.

**Generation.** Generate 01000–01006 as five-character strings in the central-office subset. One inclusive seeded draw is independent of the clock. A generated value can coincide with an assigned code. Assignment, address matching and deliverability are unchecked.
