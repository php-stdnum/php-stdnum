# Ethiopia

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Ethiopian Fayda Identification Number](#et-fin-provenance)
- [Ethiopian locality postcode](#et-postcode-source-blocker)
- [Ethiopian ordinary passport numbers](#et-passport-qualification)

<a id="et-fin-provenance"></a>

## Ethiopian Fayda Identification Number

`et.fin` · `Stdnum\ET\Fin`

Twelve ASCII digits in compact form, preserving leading zeros.

**Validation only.** Fayda issues the permanent FIN by a confidential process. A national control specification and an independently established test domain remain open.

**PARTIAL, validator only.** The National ID Program (NIDP) describes issuance after registration and deduplication of a “12-digit unique identification number now called the Fayda Identification Number (FIN)”. The FIN is the resident’s foundational identifier. Registration ID (RID), appointment confirmation, card number (FCN), alias (FAN), QR data and authentication responses have separate purposes. [NIDP, Credential Provision](https://id.gov.et/about), [NIDP, authentication and developer resources](https://id.et/authentication)

- **Representation.** **SOURCED.** NIDP specifies twelve digits and supplies the FIN by SMS. The resident portal’s “Enter 12-digit FIN Number” field label separately names the FCN/FAN. The compact profile preserves all twelve ASCII positions, including leading zeros. Other lengths, separators and alphabets fail. Historical issuance in an undocumented spelling or a decorated display can fall outside this contract. [NIDP, Credential Provision](https://id.gov.et/about), [NIDP resident portal](https://resident.fayda.et/).

- **Control, leading digits and allocations.** **UNSOURCED** for a rejecting FIN-specific rule. The program uses MOSIP. The platform documents a Verhoeff control for its UIN generator and configurable filters for restricted sequences and leading digits. NIDP's public resident-service source delegates checking to an injected UIN validator. Its eSignet proof of concept and API examples address authentication and include virtual-ID fields. These materials do not establish a dated deployment configuration applicable to all issued Ethiopian FINs. No checksum, prefix, repeated-block or first-digit rule is enforced. Transcription errors and unissued values can pass. [NIDP strategy](https://id.et/strategies), [MOSIP ID Generator](https://docs.mosip.io/1.2.0/id-lifecycle-management/supporting-components/commons/id-generator), [NIDP resident-service validator](https://github.com/National-ID-Program-Ethiopia/resident-services/blob/707e498cc826376862fffb928ec46a1644e5ebb9/resident/resident-service/src/main/java/io/mosip/resident/validator/RequestValidator.java), [Fayda platform API specification](https://nidp.atlassian.net/wiki/spaces/FAPIQ/pages/633733136/Fayda+Platform+API+Specification).

- **Period, privacy and generation.** **SOURCED** for confidential electronic issuance and the separate privacy-preserving alias under Proclamation 1284/2023, art. 11. The enrolled resident's permanent identifier can be protected by substituting an alias in credentials. The reviewed public partner material did not establish a FIN-specific fictional series or a constructive domain across deployed configurations. A Faker is withheld. [Federal Negarit Gazette, 18 April 2023, arts. 2, 11–12](https://www.ffic.gov.et/Portals/0/1284____.pdf), [NIDP eSignet demonstration](https://github.com/National-ID-Program-Ethiopia/oidc-project).

All test numbers were constructed offline. No identifier was submitted and no registration, biometric matching, identity authentication, SMS or holder lookup was performed. There is no individual reality oracle in the qualification. A masked format match establishes only the documented representation.

For the public interface, generation requires redistributable official specimens. NIDP’s partner portal issues integration credentials to approved organisations. Its published eKYC instructions accept either the enrollee’s FIN or the separate FAN alias. Neither route identifies a stable set of fictional twelve-digit FINs that NIDP permits third parties to redistribute. Reopen upon an NIDP-designated FIN test set with those rights, then independently verify every member against the twelve-position parser. [NIDP partner onboarding and eKYC](https://id.gov.et/authentication)

<a id="et-postcode-source-blocker"></a>

## Ethiopian locality postcode

`et.postcode` · `Stdnum\ET\Postcode`

**Accepted, FORMAT_ONLY.** `et.postcode` covers the Ethiopian locality postcode used in international postal addresses. The UPU's July 2002 country sheet identifies “Postcode” and specifies “4 digits to the left of the locality name”. Its home, box and postal headquarters addresses all show `1000` Addis Ababa. The UPU's August 2026 format table confirms “Ethiopia | 9999 | N”. The lexical rule is **SOURCED**: four contiguous ASCII digits. Preserve all four positions as text, including leading zeros. [UPU Ethiopia](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/ethEn.pdf) · [UPU General Addressing Issues, p. 9](https://www.upu.int/getmedia/d3a74ae8-f1f2-4c1a-ac1d-e2ef7e992159/General-Addressing-Issues)

**Independent operational evidence.** Parcelforce’s current Ethiopia guide links its September 2019 table for the globalpriority service and identifies Ethiopia Post as the delivery partner. The table labels the four-digit field “Postcode” and records the carrier's delivery area separately. Addis Ababa (`1000`) and Alem Gena (`1150`) share carrier area 1. Dire Dawa (`3000`) and Melka Jebti (`3020`) share area 2. These are locality routing examples beyond the historical headquarters specimen. No range, terminal-zero rule, locality membership, assignment check or extension to all domestic services is qualified. Structurally valid values can be unassigned. [Parcelforce Ethiopia service](https://www.parcelforce.com/worldwide-directory/ethiopia) · [Parcelforce postcode table, September 2019, p. 1](https://www9.parcelforce.com/sites/parcelforce.com/files/2024-12/ET%20Postcodes%20Sep19%20v1%20230919.pdf)

**Generation.** The native Faker makes one local draw over those four published examples, in the order above. The clock has no effect. Generation establishes neither present assignment nor deliverability.

**Domestic boundary.** Ethiopost's multi-country order form gives a generic example of 2000. Its receiving instructions cover rented boxes and collection notices. Its December 2025 Virtual Post Box launch and the geospatial institute’s digital addressing project describe different services. The UPU's 2026.1 database lists Ethiopia at level C (locality names only). Extend domestic coverage only with an Ethiopost routing specification and independently witnessed use for the additional service or area. [Pickup form](https://ethio.post/delivery/) · [Receiving mail](https://ethio.post/send-and-receive/receive/) · [Ethiopost service reforms](https://ethio.post/about/reform-activities/) · [EBC project interview](https://www.ebc.et/english/Home/NewsDetails?NewsId=774) · [UPU database notes and volume table](https://www.upu.int/getmedia/65700349-c819-4401-a04b-a3bad4b221bb/updatedDocumentsPostCodeEn)

<a id="et-passport-qualification"></a>

## Ethiopian ordinary passport numbers

**BLOCKED for validation and generation**, reviewed 24 November 2026. The
available evidence distinguishes historical number shapes, the 2004 national
book and its later biometric editions, and the February 2025 e-passport.
It does not establish the complete assigned-number syntax for an identified
ordinary generation.

- **Historical, before the 2004 design.** **CORROBORATED for a historical shape.** In Canadian IRB response ETH23780.E (18 April 1996), the Ethiopian embassy in Washington recalled “the letter P followed by five digits” from 1978 until 1989 or 1990 and E plus six digits after 1990. The Ottawa embassy confirmed only “a letter followed by six digits as of 1989”. The 1995 *Passport Handbook*, as quoted by the IRB, supports that shape for a national passport. The interviews leave the transition uncertain. Only the Washington witness supplies the specific letters. The response does not tie them to a particular ordinary model. Article 5 of Proclamation 271/1969 separately identifies ordinary, special and diplomatic passports. [Canadian IRB ETH23780.E](https://www.ecoi.net/en/document/1254536.html), [Negarit Gazeta, 22 July 1969, art. 5](https://sherloc.unodc.org/cld/uploads/res/document/proclamation-271-1969_html/Proclamation_271-1969.pdf).

- **2004 E-series and subsequent biometric editions.** **SOURCED for document and field identity.** PRADO dates ETH-AO-01001, “PASSPORT”, to 1 January 2004. Its separate ETH-AO-02001 is titled “ALIEN'S PASSPORT”. The Danish National ID Centre's 2 October 2018 mission report, pp. 1, 5, describes the national E-series biodata page and says “The passport number is laser perforated into the visa pages”. Five document classes shared the E-series. The issuer told the mission that the later biometric book looked the same, and the report could not date its introduction. Perforation identifies the repeated field. The specimen, the series name and the UV page numbering supply no rule for all printed numbers. [PRADO national book](https://www.consilium.europa.eu/prado/en/ETH-AO-01001/index.html), [PRADO catalogue](https://www.consilium.europa.eu/prado/en/prado-documents/eth/a/o/docs-per-type.html), [Danish National ID Centre](https://fln.dk/media/iiqoriad/etio351.pdf).

- **February 2025 e-passport.** **SOURCED for the transition.** The Ethiopian News Agency records the unveiling on 21 February 2025. The US State Department describes the new ordinary cover as dark blue and says “Older passports remain in use until they expire.” It distinguishes service, diplomatic and alien documents. The Immigration and Citizenship Service separately requests the lost passport number and appointment information, and lists Fayda and kebele IDs as supporting documents. These publications identify the document and application requirements but give no generation-specific positional number rule. [Ethiopian News Agency](https://www.ena.et/web/eng/w/eng_6017583), [US State Department, Passports & Other Travel Documents](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Ethiopia.html), [ICS replacement procedure](https://ics.gov.et/information/how-to-obtain-a-replacement-passport-lost-passport/), [ICS applicant notice](https://ics.gov.et/information/important-notice-for-passport-service-applicants/), [ICS portal](https://immigration.gov.et/).

**UNSOURCED for exact ordinary-class positions, mandatory prefix, significant
zeros and a constructive Faker domain.** Applying the 1996 recollection to
later books could reject genuine passports. Treating every letter as an
authorised historical prefix or the whole MRZ field as a national grammar
would admit unsupported series and unrelated values. A document-class code,
an application number, a digital identity number and a TD3 check digit each
have distinct meanings. Reopen a generation when an issuer specification or
independent document examination ties the full visual passport-number grammar
to its ordinary book. No personal-population existence check was available.

**Open questions**

**SOURCE_BLOCKED.** The IRB records two embassy recollections and a handbook. Only Washington supplies the P and E initials. The cited handbook describes the national passport without identifying the ordinary issue among the classes in Proclamation 271/1969. The February 2025 ordinary book remains a separate question. [IRB embassy interviews](https://www.ecoi.net/en/document/1254536.html) · [US reciprocity schedule](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Ethiopia.html)

stdnum-js 1.16.0 accepts the complete cleaned field matching `E[A-Z]?[0-9]{6,7}`. The module additionally cites a diplomatic PRADO record and Wikipedia. Its examples exercise E/six digits and EP/seven digits. The rule excludes the attested earlier P family and permits an unqualified second letter and seven-digit suffix. The unchanged specs in 1.16.0 and 1.17.5 contain 2 positive and 4 negative validation cases and one formatting case. No fixture identifies an issued class or generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/et/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/et/passport.spec.ts) · [Comparison normalization, checksum and Python coverage](travel-and-post.md#national-passport-numbers)

**Reopen on new evidence only.** An ordinary-class link for the historical embassy grammar, or full assigned positions for the 2004 or 2025 ordinary book. Validation and native generation remain blocked.
