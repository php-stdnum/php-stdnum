# Oman

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Historical Omani ordinary passport number](#om-passport-provenance)
- [Omani VAT identification number (qualified national forms) (VATIN)](#om-vatin-provenance)
- [Omani postcode](#om-postcode-provenance)

<a id="om-passport-provenance"></a>

## Historical Omani ordinary passport number

`om.passport` · `Stdnum\OM\Passport`

Eight ASCII decimal digits.

**Validation only.** The historical examples do not establish a constructive serial domain.

**PARTIAL / FORMAT_ONLY, validator-only.** `om.passport` supports the historical eight-digit visual number on the ordinary machine-readable editions introduced in 1999 and 2005. The canonical form preserves all eight ASCII digits, including leading zeros.

**SOURCED for the authority and class.** Article 3 of the Omani Passport Law distinguishes the ordinary passport from diplomatic, special, mission and temporary travel documents. The Directorate General of Passport and Residence of the Royal Oman Police issues passports. Its renewal procedure requires the prior passport, ID card and e-application number separately. The US Department of State identifies the ordinary book by its red cover. The available application guidance supplies no passport-number algorithm. [Passport Law, Royal Decree 69/97, art. 3](https://qanoon.om/p/1997/rd1997069/), [Royal Oman Police issuance](https://www.rop.gov.om/english/e_passport.aspx), [US reciprocity schedule](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Oman.html).

**CORROBORATED for the historical decimal envelope** (`om-passport-historical-decimal`). Both ordinary biodata pages identify the state OMN, type P, “Passport No.” and a separate “ID No.”. The 1999 and 2005 page examples show eight zeros in the passport field. The MRZ adds a filler and a check digit. Independent evidence of assigned values comes from Royal Decree 110/2006, article 1, in Official Gazette 826, p. 6. It identifies two different numbers as “جواز سفر عماني رقم” (Omani passport number). Both have eight decimal positions and retain two leading zeros. The decree prints Arabic-Indic numerals, and the Latin-script passport fields show Western decimal digits. The decree does not specify either book’s edition or class. Its two distinct issued spellings corroborate the width independently of the two ordinary specimens. Public tests contain synthetic numbers. [PRADO 1999 model](https://www.consilium.europa.eu/prado/en/OMN-AO-01001/index.html), [1999-model biodata page](https://web.archive.org/web/20190330054327id_/https://www.consilium.europa.eu/prado/images/121048.JPG), [PRADO 2005 model](https://www.consilium.europa.eu/prado/en/OMN-AO-01002/index.html), [2005-model biodata page](https://web.archive.org/web/20190330054334id_/https://www.consilium.europa.eu/prado/images/121352.JPG), [original Gazette page](https://web.archive.org/web/20240703035942id_/https://data.qanoon.om/ar/rd/2006/2006-110.pdf).

**SOURCED for the electronic specimen only.** The ordinary book introduced on 19 November 2014 shows a nine-character “Passport No.” comprising JL and seven decimal characters. The ID number is independently labelled, and the MRZ places a verifier after the complete passport number. An individual illustrated serial supplies no allocation or independent constructive range. Danske Bank's eight-digit Omani field is explicitly a national identifier. Its template gives no support for any Omani passport series. [PRADO 2014 model](https://www.consilium.europa.eu/prado/en/OMN-AO-01003/index.html), [biometric biodata page](https://web.archive.org/web/20190330054340id_/https://www.consilium.europa.eu/prado/images/305771.jpg), [bank identifier list, p. 8](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED** for a current edition-wide grammar, historical assignment ranges, a productive Faker subset, a booklet or perforation equivalence, separators and a national checksum. The historical profile can reject genuine modern passports and accept unassigned serials and unrelated eight-digit identifiers. No live holder-level reality check was made. String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence.

Keep the historical field validator-only for the first stable release. The two PRADO editions supply one distinct, parser-compatible placeholder. The Council expressly permits linking and requires authorisation for redistribution of PRADO materials. No permission to reuse the passport field as a distributable fixture was established. The Gazette entries identify issued passports. Reopen for express permission covering the historical placeholder, or an issuer-designated and redistributable set of eight-digit fictional ordinary passport fields. [Council copyright notice, PRADO limitations](https://www.consilium.europa.eu/en/about-site/copyright/)

<a id="om-vatin-provenance"></a>

## Omani VAT identification number (qualified national forms) (VATIN)

`om.vatin` · `Stdnum\OM\Vatin`

OM and nine decimal positions followed by one decimal digit or X. Compact ASCII case folds to uppercase.

**Generation.** Generate OM followed by ten digits for the July 2026 PINT-OM invoice field. National terminal-X values and the historical issuer control remain outside this numerical profile.

**Accepted for the two evidenced national forms.** The Oman Tax Authority (OTA) issues a registration certificate to a taxable person. Its VAT Law defines “Person” as “Any natural or juristic person” and Article 64 requires the holder to use the tax identification number on communications, invoices and returns. The OTA-issued Bank Muscat VAT Registration Certificate gives a VATIN effective 16 April 2021 and prints its certificate and commercial registration numbers in separate fields. The Tax Authority’s verification page has separate VATIN, tax card and commercial registration inputs. `om.vatin` has Vat, Tax, Person and Company facets. These describe registration purposes and possible holders. [VAT Law, arts. 1, 62 and 64](https://tms.taxoman.gov.om/portal/documents/20126/1414820/VAT+Law+.pdf/9cbe8926-066b-d48d-2b7f-14f41b4c19a8?t=1733169733344) · [OTA certificate published by the bank](https://www.meethaq.om/en/about/Documents/VAT.pdf) · [OTA verification form](https://tms.taxoman.gov.om/portal/vatin-validation)

- **Prefix and decimal form.** **SOURCED.** OpenPeppol eDEC 9.7 entry 0248 names “Oman Value Added Tax Identification Number (VATIN)” and gives `OM[0-9]{10}`. PINT-OM IBR-003-OM, issued 29 July 2026, prescribes the same twelve positions for seller, buyer and third-party VATINs in its electronic invoice. Apply this syntax to that numerical form and preserve every position, including zeros. A parsed national value cannot certify Peppol conformance or endpoint registration. [eDEC scheme 0248](https://docs.peppol.eu/edelivery/codelists/v9.7/Peppol%20Code%20Lists%20-%20Participant%20identifier%20schemes%20v9.7.html) · [PINT-OM invoice rules](https://docs.peppol.eu/poac/om/pint-om/trn-invoice/rule/PINT-jurisdiction-aligned-rules/).

- **National terminal X.** **SOURCED** for its existence. The OTA’s Fawtara rollout service labels its “Full VATIN” input “Starts with OM, followed by English digits 0-9 or the letter X”. Sohar International Bank publishes its own VATIN with nine digits and a trailing X. **CORROBORATED** for restricting X to the last of ten positions in the national profile (`om-vatin-terminal-position`). The 5,947 distinct entries supplied with the OTA’s rollout page comprised 5,413 decimal and 534 terminal-X VATINs. All had a twelve-character total width. This finite population cannot exclude another historical spelling. A digit-only national rule would reject the bank’s registration. An interior X would extend beyond both observed forms. PINT and eDEC describe the narrower decimal field. [OTA rollout checker](https://tms.taxoman.gov.om/portal/en/potential-rollout-checking) · [Sohar International Bank, VAT registration](https://www.sib.om/vat).

- **Spelling.** **SOURCED** for compact presentation and a case-folding convenience. The OTA checker folds case during data entry. Accept the compact spelling in ASCII upper or lowercase and store uppercase. The checker also strips punctuation and whitespace and excludes group registrations for its own rollout question. Those are interface decisions. This scalar accepts compact input, including group-shaped VATINs, without making a group or residency determination. [OTA rollout checker](https://tms.taxoman.gov.om/portal/en/potential-rollout-checking).

- **Control and generation.** **UNSOURCED** for a complete allocation or checksum equation. The certificate, OTA guidance, rollout page, PINT and eDEC supply no independently qualified weights across all positions, holder classes and periods. The validator admits unissued numbers, transpositions and arbitrary final digits or X. The authority’s register entries and the published bank registrations represent taxpayers and are excluded from generation. A form placeholder does not establish a fictional range.

At Python development commit `7ddf2ed279bbd46c44c6661f3bdaaac29d3adf0c`, the implementation accepts numeric and terminal-X forms, removes spaces and hyphens, and enforces a partial calculation over five suffix positions. The module acknowledges that four weights are unknown. All 5,947 observed rollout keys also passed that implementation. This population does not qualify the missing coefficients or establish the rule for another registration series. Independent synthetic values distinguish the two contracts. No upstream code, directory or taxpayer lookup is used at runtime. [Pinned Python development module](https://github.com/arthurdejong/python-stdnum/blob/7ddf2ed279bbd46c44c6661f3bdaaac29d3adf0c/stdnum/om/vat.py)

The sensitive-identifier policy covers natural-person registrants. String conversion and JSON return canonical text. Select the masked format for display. Canonical text is available through the ordinary value accessors. Typed framework fields support editing and persistence. Offline validation leaves actual assignment, cancellation, taxpayer identity and invoice entitlement unverified.

**Native generation.** Generate OM followed by ten digits for the July 2026 PINT-OM invoice field. National terminal-X values and the historical issuer control remain outside this numerical profile. 2 decimal draws, 0–99999 each, each padded to five digits after OM. The injected clock is ignored. Local fixtures can coincide with an issued value.

<a id="om-postcode-provenance"></a>

## Omani postcode

`om.postcode` · `Stdnum\OM\Postcode`

`om.postcode` covers the Omani postal-routing field. Oman Post’s office locator gives 100 and 114 for Hai Al Mina/Muscat, 112 for Ruwi and 311 for Suhar. The UPU identifies the field “Postcode” with “3 digits above the locality name.” Its examples distinguish box 15 from postcode 133 and show 311 for Sohar. The first position identifies the region and the final two the office. [UPU Omani addressing sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/omnEn.pdf) · [Oman Post office locator](https://www.omanpost.om/office-locator)

**Scope.** SOURCED for three contiguous ASCII digits. The older country sheet lists administrative regions and modern Oman Post lists offices across governorates including Dhofar and Musandam. The field does not identify a P.O. box, a street or a particular premises. Changing administrative divisions and office allocations are outside the structural parser. It retains initial zeroes in lexical inputs without asserting an assigned zero-series.

**Generation.** 100–199, the three-position lexical family used by the Muscat offices. The generator uses a single inclusive uniform draw and ignores the clock. Generated text can coincide with an assigned postcode. Assignment, address matching and deliverability remain unchecked.
