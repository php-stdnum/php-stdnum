# Cyprus

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Civil and tax identifier scope](#cy-personal-number-skip)
- [Cypriot VAT (ΦΠΑ)](#cy-vat-provenance)
- [Cypriot passport numbers: qualified ordinary historical and biometric representations](#cy-passport-provenance)
- [Cyprus Post postcode](#cy-postal-code-provenance)

<a id="cy-personal-number-skip"></a>

## Civil and tax identifier scope

Cyprus has a [VAT validator](#cy-vat-provenance). No separately sourced personal-number validator covers these other fields.

- **National identity card (*Αριθμός Ταυτότητας*).** Cyprus Social Insurance Services' employer upload uses eight zero-filled digits. Microsoft's Purview model describes no checksum. This is **CORROBORATED** for the secondary model only. The issuing authority's card-number formation is unknown. An MRZ check belongs to the transcription field.

- **Civil or population-register number.** A separate unified civil number remains unidentified in the TIN sheets and library documentation. Any claim of absence is **UNSOURCED**.

- **Social Insurance Number (*Αριθμός Κοινωνικών Ασφαλίσεων*).** The Social Insurance Services' *Information for text file creation*, Input Code 03, specifies eight zero-filled digits for its upload. That receiving format is **SOURCED**. A secondary description gives a typical six-digit serial. Neither establishes an internal checksum.

- **Tax Identification Code (*Αριθμός Φορολογικής Ταυτότητας*).** The Cyprus/OECD sheet (28 April 2023) and EU TIN sheet (23 November 2023) give eight digits and a Latin check letter, with individual leading digit 0, 6 or 9. DG TAXUD FS-TIN v7.00 (22 November 2024), §2.5 table 10, publishes candidate arithmetic, **CORROBORATED** for national formation.

The identical-looking VAT and individual TIN spellings do not establish that the identifiers always coincide. The relationship across historical registrations and the TFA population, the official control alphabet and the scope of the calculation remain open. Eight historical leading-6 observations support the arithmetic on those examples. Generation in the VAT profile supplies no guarantee for a separately issued personal number.

<a id="cy-vat-provenance"></a>

## Cypriot VAT (ΦΠΑ)

`cy.vat` · `Stdnum\CY\Vat`

8 national digits plus computed control letter; existing VAT/TIN attachment and control applicability remain limited.

**Generation.** One zero-padded eight-digit body and its unique local check letter.

### Validation rules

- Separators (whitespace, hyphen, dot, slash, comma, colon) are stripped and the value is upper-cased, so a lower-case check letter is accepted after normalisation. **Library policy**.
- An optional leading `CY` country code is removed before validation. **Library policy**.
- Alphabet: digits and upper-case Latin letters A-Z only; an empty value or any other character is InvalidFormat. **Corroborated**.
- Length: exactly 9 characters, with the implementation requiring a final letter. **Corroborated**.
- Structure: the first eight characters must be digits (InvalidFormat otherwise). **Corroborated**.
- Check letter: apply the odd-position transform and sum mod 26 to A-Z; it must equal the ninth character (`cy-vat-check-letter`, `cy-vat-tin-attachment`). **Corroborated**.
- No range-specific rule for leading-6 TFA-shaped values; the same implemented calculation applies. **Corroborated**.
- No "cannot start with 12" rule: a `12…` value with the implemented control passes (`cy-vat-no-12-rule`). **Unsourced**.
- Facet (BranchFaceted::kinds()): every valid value reports Kind::Vat. **No separate grade**.
- Facet (BranchFaceted::kinds()): a value whose first digit is 0, 6 or 9 also reports Kind::Person — a possibility ("may be an individual's"), not a proven holder class (`cy-vat-person-possibility`). **Unsourced**.
- Facet (BranchFaceted::kinds()): leading 1-5, 7 or 8 reports Vat only; Person is withheld. **Unsourced**.
- Facet: Kind::Tax is never reported. **Library policy**.
- EU-dispatcher path only (fromNationalNumber): a national number that still starts with `CY` after separator stripping is a doubled prefix and is InvalidFormat. **Library policy**.

**Rule sources**

- BMF VAT construction publication, November 2020, p. 20 (foreign official presentation corroboration). «CY - Zypriotische UID»
- Cyprus/OECD sheet describes TIN; the CfR exporters guide (7 April 2022, p. 2) gives exact VAT format, while BMF November 2020 p. 20 permits a letter or digit at the end. «Cyprus CY99999999L» (CfR); «CY - Zypriotische UID» (BMF)
- CfR exporters guide (7 April 2022, p. 2) and BMF November 2020 p. 20; foreign official compilations, not competent Cyprus formation text.
- CfR exporters guide (7 April 2022, p. 2) and BMF November 2020 p. 20, exact VAT rows; TIN identity is not presumed.
- FS-TIN v7.00 §2.5/Table 10 publishes the TIN equation; dependent implementation lineage and finite VAT observations corroborate its application here. Competent VAT attachment remains missing.
- Eight 6-led Peppol samples recorded 2026-07-14; self-reported directory values and finite arithmetic agreement, not universal TFA or issuer proof.
- No competent VAT first-digit rule obtained; dropped oracle-lineage restriction is not a source for issuance.
- [DG TAXUD — ANNEX 2: VAT IDENTIFICATION NUMBER (vat_in_ec_annexii.pdf)](https://taxation-customs.ec.europa.eu/document/download/f11bcabd-0b94-4e33-98d3-1d678daa2ee8_en?filename=vat_in_ec_annexii.pdf) — European Commission, DG TAXUD, retrieved 2026-07-23. «CY Arithmos Egrafis FPA ('Αριθμός Εγγραφής Φ.Π.Α.')»
- [EU TIN Portal — TINs Country Sheet: Cyprus (CY) (a necessary condition for individuals); Cyprus Tax Department (all new T.I.N.s start with 6 since 27 March 2023)][source-1] — European Commission, DG TAXUD - European TIN Portal, Version 23/11/2023; retrieved 2026-07-23. «The first digit is always 0 (zero), 6 (six) or 9 (nine) for individuals.»
- The TIN sheet gives a necessary individual condition, but applying it to VAT depends on the unresolved attachment. This facet behavior is retained, not newly verified. «The first digit is always 0 (zero), 6 (six) or 9 (nine) for individuals.» (TIN sheet)
- Separate Tax/VAT registration procedures do not prove different numerical identifiers. NoTax remains the library policy pending competent relationship evidence.

### Limits of the evidence

- **UNSOURCED.** The TIN-derived `person` possibility and exclusion mapping (`cy-vat-person-possibility`). The TIN country sheet gives the individual 0/6/9 condition and the recorded TFA notice gives all new TINs leading 6; neither establishes their exact application to VAT without the missing attachment **Open question.** A Cyprus Tax Department VAT/TIN relationship and period-aware holder mapping

- **CORROBORATED.** mod-26 check letter and its VAT applicability (`cy-vat-check-letter`, `cy-vat-tin-attachment`). FS-TIN v7.00 publishes the TIN equation. The Cyprus TIN sheets, VAT registration material and original FAQ 29/PAYE retrieval attempts did not supply a competent VAT attachment; original FAQ/PAYE targets returned 403 in the recorded source review **Open question.** A Cyprus Tax Department VAT-specific rule or explicit same-number statement with populations, periods, final alphabet and exceptions

### Issuance and scope

**Identifier `CY.VAT` — Αριθμός Εγγραφής Φ.Π.Α.**

- **Issuing authority:** Cyprus Tax Department, Ministry of Finance (registration in the VAT Register)
- **English name:** VAT registration number
- **Format corroboration:** foreign official VAT tables give CY + eight digits + a control position; CfR specifies a letter while BMF permits a letter or digit. The implementation remains letter-only.

**Uses in the registry**

- **Tax** — undeclared. The Tax Department registration instructions mention the VAT Register, form T.D. 1101 and the TIN. They do not establish a separate general tax use for the VAT registration number.
- **Vat** — issued for this purpose, `Kind::Vat` declared (`TAXUD-ANNEX2`). «CY Αριθμός Εγγραφής Φ.Π.Α. / Arithmos Egrafis FPA».

### Sources

- [ANNEX 2: VAT IDENTIFICATION NUMBER (vat_in_ec_annexii.pdf, linked from 'VAT identification numbers')](https://taxation-customs.ec.europa.eu/document/download/f11bcabd-0b94-4e33-98d3-1d678daa2ee8_en?filename=vat_in_ec_annexii.pdf). European Commission, DG TAXUD. Current, accessed 2026-07-23. `TAXUD-ANNEX2`. Exact quotation unverified.

- [Registering for income tax and value added tax (VAT)](https://www.businessincyprus.gov.cy/doing-business-in-cyprus/start-your-business/registering-for-income-tax-and-value-added-tax/). Point of Single Contact Cyprus (businessincyprus.gov.cy), Ministry of Energy, Commerce and Industry, Republic of Cyprus. Current, accessed 2026-07-23. `CY-BIC-REG`. Exact quotation unverified.

- [Jurisdiction's name: Cyprus - Information on Tax Identification Numbers, Date 28 April 2023](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/cyprus-tin.pdf). OECD (jurisdiction-supplied by Cyprus). Current, accessed 2026-07-23. `OECD-CY`. Exact quotation unverified.

- [TAX IDENTIFICATION NUMBERS (TINs) Country Sheet: Cyprus (CY), Version 23/11/2023 (file TIN_by_country_en/TIN_-_country_sheet_CY_en.pdf in the portal's current country-sheet bundle)][source-1]. European Commission, DG TAXUD - European TIN Portal. Current, accessed 2026-07-23. `EUTIN-CY`. «99999999L 8 digits and 1 letter The first digit is always 0 (zero), 6 (six) or 9 (nine) for individuals.... TIN in Cyprus is issued upon registration to the Tax Authority Data Base. TIN is known as Tax Identification Code (TIC).»

### Related identifiers

- **`CY.TIN` — Tax Identification Number / T.I.N. / Tax Identification Code / T.I.C.** (Cyprus Tax Department, Ministry of Finance (registration in the Tax Register via the TAX FOR ALL / TFA portal)). The authority issues it for: person, tax, company. ⚠ The quote behind person, company does not name the identifier. Sources: [OECD (jurisdiction-supplied by Cyprus)](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/cyprus-tin.pdf), [European Commission, DG TAXUD - European TIN Portal][source-1], [Cyprus Tax Department, Ministry of Finance, Republic of Cyprus](https://www.mof.gov.cy/mof/tax/taxdep.nsf/3d27cd9bafe2bed8c22581ae003e8c2d/A030E6F71B1D5F9AC22589A500453380/$file/New%20TIN%20Format%2004052023.pdf), [Cyprus Tax Department (Department of Inland Revenue), Ministry of Finance, Republic of Cyprus](https://www.mof.gov.cy/mof/tax/taxdep.nsf/All/F916AB10266CD23AC22581EF003A925F), [Point of Single Contact Cyprus (businessincyprus.gov.cy), Ministry of Energy, Commerce and Industry, Republic of Cyprus](https://www.businessincyprus.gov.cy/doing-business-in-cyprus/start-your-business/registering-for-income-tax-and-value-added-tax/).

- **identity-card number** (`cy-identity-card-number`, related type `Stdnum\CY\Vat`): declared, not recognised offline. Sources (retrieved 2026-10-25): [Ο περί Αρχείου Πληθυσμού Νόμος του 2002 (141(I)/2002)](http://www.cylaw.org/nomoi/enop/non-ind/2002_1_141/full.html) — House of Representatives (cylaw.org consolidated text, unofficial), amendments to 224(I)/2025; [Information for text file creation](https://sisweb.mlsi.gov.cy/icms-cont/uploads/2021/02/file-upload-eng.pdf) — Social Insurance Services (not the issuer of this number), Last-Modified 18 February 2021. The number of the identity card the Director of the Civil Registry and Migration Department issues. Ο περί Αρχείου Πληθυσμού Νόμος 141(I)/2002 (read on cylaw.org, an unofficial consolidation including amendments to 224(I)/2025) names it, «Ο εκλογικός κατάλογος περιέχει τον αριθμό εκλογέα, το επώνυμο, το όνομα, τον αριθμό δελτίου ταυτότητας», and leaves the card's details to the Director: «Η μορφή, ο τύπος, τα σχέδια και οποιαδήποτε άλλα στοιχεία σχετικά με το δελτίο ταυτότητας αποφασίζονται από το Διευθυντή» No issuer format publication was obtained; the only width found is the Social Insurance Services' upload field «Identity Card Number 8 99999999», numeric and zero-padded, in a specification that is not the issuer's. `CY\Vat` accepts a nine-character VAT-shaped value (eight digits and a letter), so an eight-digit value is `InvalidLength`; this does not establish TIC/VAT identity. No `matches` predicate: no discriminating check was obtained, the social-insurance and alien-registration numbers fill identical eight-digit fields, and an eight-digit string is also a TIC with its letter dropped.
- **social-insurance number** (`cy-social-insurance-number`, related type `Stdnum\CY\Vat`): declared, not recognised offline. Sources (retrieved 2026-10-25): [Information for text file creation](https://sisweb.mlsi.gov.cy/icms-cont/uploads/2021/02/file-upload-eng.pdf) — Social Insurance Services, Ministry of Labour, Welfare and Social Insurance, Last-Modified 18 February 2021. The number the Social Insurance Services (Ministry of Labour, Welfare and Social Insurance) register an insured person by. Their e-filing specification (*Information for text file creation*, sisweb.mlsi.gov.cy, Last-Modified 18 February 2021) defines the field, «Social Insurance Number 8 99999999 Mandatory field», and adds «In numeric fields, the numbers should be inserted with zeros at the beginning until the completion of digits which are required for each field.» — an eight-digit numeric upload representation. This field definition does not itself prove the absence of an internal checksum. `CY\Vat` refuses such a value as `InvalidLength`. No `matches` predicate: the zero-padded eight-digit representation is shared with the identity-card and alien-registration numbers of the same specification and cannot be told from a mistyped TIC.
- **Alien-registration number — not declared** (searched 2026-10-25): the
  number of the Alien Registration Certificate the Civil Registry and Migration Department
  issues is named only by documents that are not the issuer's and are not legal acts — the
  Social Insurance Services' upload specification ("Aliens Registration Number", an
  eight-digit field) and a Department of Lands and Surveys leaflet ("ID/ARC number"). No
  CRMD publication or act naming it was obtained (not read: the Aliens and Immigration Law,
  Cap. 105, and its regulations; Law 7(I)/2007), and whether an EU citizen's registration
  certificate number belongs to the same class is not stated, so there is no source a row
  could quote. It is refused as `InvalidLength`.

Further source material: [FS-TIN v7.00, 22 November 2024, §2.5/Table 10](https://taxation-customs.ec.europa.eu/document/download/d416448b-e055-472d-b0e0-4ffc07a7a407_en) · [Austrian BMF's authorized cross-country VAT publication, November 2020, p.20](https://www.bmf.gv.at/dam/jcr:d6794f8f-d321-43df-9840-1a841f9bf5dc/BMF_UID_Konstruktionsregeln_Stand_November%202020.pdf) · [transfer-pricing FAQ29](https://www.gov.cy/mof-tax/en/documents/transfer-pricing/frequently-asked-questions/) · [CfR guide, updated 7 April 2022, p. 2](https://web.archive.org/web/20220625014705id_/https://cfr.gov.mt/en/vat/general_information/Documents/01.%20Exporters%20and%20Intra-Community%20Suppliers.pdf) · [Malta Commissioner for Revenue, country VAT formats](https://cfr.gov.mt/en/vat/general_information/Documents/01.%20Exporters%20and%20Intra-Community%20Suppliers.pdf)

<a id="cy-passport-provenance"></a>

## Cypriot passport numbers: qualified ordinary historical and biometric representations

`cy.passport` · `Stdnum\CY\Passport`

This profile covers **PARTIAL** ordinary-passport scope.
`Stdnum\CY\Passport` accepts E or J followed by six decimal digits, or K or L
followed by eight decimal digits. Input is exact uppercase ASCII, significant
zeros are retained, and detection is FORMAT_ONLY. The Faker samples only the
L-plus-eight-digit lexical subset illustrated by the issuer's 2020 specimen.
It does not model allocation, generations, issue dates or national checksums.

This union preserves distinct qualified historical representations without
claiming all Cypriot document classes, archival formats or 2026 issuance-system
numbering are covered. Parsing proves no issuance, authenticity, holder identity,
status, nationality, uniqueness, nonassignment, expiry or travel eligibility.
P/PP document-type codes and separate ICAO MRZ controls are not serial prefixes
or national check digits. TD3 and earlier national passport APIs are unchanged.

No personal passport dataset, holder
search, external passport-validation service or authority submission was used.
Only published illustrative values, a labelled SPECIMEN and synthetic lexical
strings enter tests; document images and full MRZs are not committed.

1. **Historical E and biometric K — SOURCED for the stated reporting-era
   representations.** The CySEC-hosted
   [ESMA MiFIR data-reporting Q&A,18 December 2017](https://www.cysec.gov.cy/CMSPages/GetFile.aspx?guid=0a8efe5d-dcfe-47ca-9e59-651fa7ea8e34),
   document ESMA70-1861941480-56, printed page 24, explicitly names Cyprus's
   “National Passport Number” and gives E123456 and K12345678 as examples.
   It associates E-plus-six with passports issued before 13 December 2010 and
   K-plus-eight with biometric passports issued afterwards. The row names the
   Civil Registry Department of the Ministry of Interior as issuer. These are
   passport numbers, rather than identity-card numbers, application references,
   MRZ controls or document-type codes. The historical row is retained as
   evidence for its named forms, without universalizing its generation claims.

2. **ESMA applicability and numbering correction — SOURCED context.** The actual
   2017 PDF calls this section 15, question 2, last updated 5 October 2017; section 24,
   question 2 is the numbering in the later edition. Its Cyprus and Czech rows
   occur on printed 24; its Lithuanian row is on printed 26. The independently
   opened [official ESMA PDF](https://www.esma.europa.eu/sites/default/files/library/esma70-1861941480-56_qas_mifir_data_reporting.pdf)
   is dated 31 March 2023, with question 24.2 last updated 28 September 2020. It still
   repeats the E/K description on printed 61 and explicitly stops updates after
   31 December 2023. ESMA's [current Q&A guidance](https://www.esma.europa.eu/publications-and-data/questions-answers)
   confirms archived PDFs are not updated after 2023 and describes the answers
   as nonbinding supervisory guidance. The table concerns transaction reporting
   under Regulation 2017/590, not comprehensive passport-issuance legislation.
   Its silence about later series cannot reject those series.

3. **J-plus-six historical ordinary series — SOURCED.** Council PRADO
   [CYP-AO-03001](https://www.consilium.europa.eu/prado/en/CYP-AO-03001/index.html)
   identifies an ordinary passport issued to Cypriot nationals, first issued
   5 September 2002. Its description explicitly compares “the J000000 series”
   with “the E000000 series”. That notation independently qualifies the J-plus-
   six representation omitted by ESMA's simplified history. No expiry or exact
   series-allocation boundary is inferred from the model's first-issue date.

4. **L prefix and eight-digit illustrated suffix — SOURCED specimen;
   CORROBORATED lexical generalization.** PRADO's
   [CYP-AO-04002](https://www.consilium.europa.eu/prado/en/CYP-AO-04002/index.html)
   identifies the ordinary 2020 model first issued 24 July 2020 and explicitly
   says its serial “starts with the letter "L" whereas the previous series
   started with "K"”. The issuer's older CSCA
   [Electronic Passport/Travel Document page](https://csca.crmd.moi.gov.cy/EPassport)
   separately labels ordinary 2020/2010, diplomatic, service, refugee and alien
   documents. Under Ordinary Passport 2020 its
   [P_2020.png specimen](https://csca.crmd.moi.gov.cy/images/P_2020.png)
   displays national number L00000000, marked SPECIMEN. The following MRZ
   control 7 is separate and is not part of that national number. The image
   bytes were independently viewed by the researcher and implementer. The
   old server's certificate-chain validation failed locally; the public page
   and category were independently corroborated through official indexed text,
   and anonymous HTTPS retrieval with certificate validation disabled obtained
   the specimen. This acquisition limit is retained; no stronger channel
   assurance is claimed. The specimen establishes the observed representation,
   not exhaustive allocation or a universal grammar for every later passport.

5. **Current issuer, type-code changes and 2026 transition — SOURCED context;
   current serial completeness remains open.** The current Ministry of Interior
   [passport guidance](https://www.gov.cy/moi/en/documents/passports/)
   identifies the Civil Registry Law and biometric issuance. Its
   [passport-specimen index](https://www.gov.cy/moi/en/documents/passports/passport-specimens/)
   currently lists ordinary 2026, 2020 and 2010 specimens separately from diplomatic,
   service, refugee and alien documents. Indexed official text states ordinary
   document type P becomes PP from 15 December 2025; PRADO04002 independently
   records the same change. These type fields cannot source a PP serial prefix.
   The Ministry's [CSCA transition notice](https://www.gov.cy/moi/en/ministry/departments/civil-registry-section/registry-office-2/supreme-certification-authority-of-the-republic-of-cyprus-for-the-purposes-of-issuing-biometric-passports-biometric-identity-cards-and-biometric-residence-permits/)
   names Council decisions 11 June 2025/27 August 2025 and contract 1/2023/ΤΑΠΜ/ΚΔ,
   with new integrated issuance planned for mid-2026. Neither the notice nor
   readable indexed specimen-page text states the 2026 national serial grammar.
   Direct gov.cy pages/media acquisition returned 403; the 2026 specimen image
   could not be inspected. Therefore no claim that 2026 numbering is unchanged
   or fully supported is made. The known 2010/2020 union remains useful within
   its explicitly limited scope; a future qualified conflicting format requires
   an additive update. No prefix or checksum was invented for the transition.

6. **Allocation, zeros and representation residual
   (`cy-passport-allocation-history`).** The reviewed authority material does not
   enumerate all assigned numbers or prove suffix allocations. Decimal 0–9,
   including leading and all-zero bodies, are admitted in the named families.
   No zero ban or assigned-series inference is added. The union admits 202 million
   lexical strings, including unissued/unallocated combinations; this is the
   deliberate false-positive exposure of lexical validation. Lowercase, outer
   whitespace, separators, Unicode lookalikes and OCR repairs are not normalized.
   Exact input and full masks are library boundary policies, not evidence of
   national issuance rules. No national checksum was established by the reviewed
   sources, so none is enforced or inferred from an MRZ.

7. **Pinned JS comparison — PARTIAL identity coverage.** The actual stdnum-js
   1.16.0 archive commit c9b0b954ba054297733b887f875b4fefd9f8b38b `cy/passport`
   accepts any uppercase letter followed by six through eight digits after broad
   Unicode/case/separator cleanup. That includes seven-digit suffixes and other
   prefixes not qualified here. PHP intentionally uses the narrower declared
   source families and established sensitive boundaries. The mapping is PARTIAL;
   source identity overlap does not establish semantic or normalization parity.

9. **Missing issuer examples and sensitive policy.** No personal existence oracle or
   issued-personal population was used. The published illustrations and specimen
   support their stated representations, not absence of false negatives across
   all issued passports.2026 serial completeness, broader archival generations,
   diplomatic/service/emergency classes and refugee/alien travel documents remain
   unqualified.  String conversion and JSON return canonical text. Select the masked format for display.

<a id="cy-postal-code-provenance"></a>

## Cyprus Post postcode

`cy.postal_code` · `Stdnum\CY\PostalCode`

`cy.postal_code` validates the Ταχυδρομικός κώδικας postal-routing field. The Cyprus Post profile names the “Postcode” and specifies four digits. Its printed 6036 Larnaka domestic example omits CY-, while inbound examples use CY-2008 at Strovolos and CY-3304 for a Limassol box. It explicitly states “For domestic mail, the ISO-2 code and country name are not required.” Cyprus Post publishes its own postal-code directory and lookup. [UPU and Cyprus Post, March 2023](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/cypEn.pdf) · [Cyprus Post directory](https://www.cypruspost.post/en/find-postal-codes)

**SOURCED** for four contiguous decimal positions in the Cyprus Post domestic field. The inbound country prefix belongs to the address line. Numeric districts, streets and boxes are not allocated by this parser. This decision covers only routing under Cyprus Post. It does not extend the profile to other administrations, special routes, all addresses on the island or earlier systems.

**Generation.** One inclusive uniform draw from 0 through 9999, zero-padded to 4 digits. Generated text can coincide with an assigned code. Assignment, address matching and deliverability are unchecked.

[source-1]: https://ec.europa.eu/taxation_customs/document/download/72b3eef6-59a9-4755-b1d5-b86a7252655d_en
