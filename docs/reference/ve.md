# Venezuela

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Venezuelan ordinary passport number, nine-digit family](#ve-passport-provenance)
- [Venezuelan Registro Único de Información Fiscal](#ve-rif-provenance)
- [Venezuelan zona postal](#ve-zona-postal-provenance)

<a id="ve-passport-provenance"></a>

## Venezuelan ordinary passport number, nine-digit family

`ve.passport` · `Stdnum\VE\Passport`

**PARTIAL / FORMAT_ONLY.** The visual passport number consists of nine ASCII
digits, including leading zeros, in the ordinary series witnessed on books
issued in 2011 and 2012. The lexical Faker fixes the witnessed initial zero
and draws the remaining eight digits.

**SOURCED for identity and field.** SAIME issues the ordinary national passport.
The June 2021 reprint of Decree 4.471 defines the ordinary passport in art. 18.
Article 14 separately names the document type, “Número de pasaporte” and
national identification number or cédula. Articles 12–13 describe the book
and its specifications. The U.S. State Department describes the later
extension foil, which is placed inside an existing passport. An extension
expiry date, a new application and the identification number supplied to
SAIME are separate data. [Gaceta Oficial 6.626, Decree 4.471, arts. 12–14, 18](https://dhqr.me/wp-content/uploads/2021/09/axAlxU96d5q.pdf), [U.S. State Department, Passports and Other Travel Documents](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Venezuela.html).

**CORROBORATED for the nine decimal positions and lexical subset**
(`ve-passport-nine-digit-series`). PRADO dates ordinary edition VEN-AO-02001
to 1 May 2011. Its masked biodata illustration exposes the leading zero under
the bilingual passport-number label. Page 3 has separate letterpress and
perforated markings. A published notarial filing independently reproduces
two different personalised books, issued in May 2011 and January 2012. Both
show nine decimal digits beginning with zero in the visual field, distinct
from the personal number. Their MRZ repeats the document field before a
separate control. USCIS's country-specific instruction for the most recently
issued Venezuelan passport reads “Provide a 9-digit passport number.”
Danske Bank independently specifies the same nine decimal positions.
Together the field images and receiving instructions support the lexical
grammar. Public tests use synthetic numbers. [PRADO VEN-AO-02001](https://www.consilium.europa.eu/prado/en/VEN-AO-02001/index.html), [PRADO biodata image](https://wayback.archive-it.org/all/20190330060639id_/https://www.consilium.europa.eu/prado/images/296970.jpg), [notarial filing, PDF pp. 15–16](https://ecuadorpapers.org/ocr/145287%20DAZMEDICAL%20CIA.%20LTDA./general/Escritura%20Cesi%C3%B3n%20Participaci%C3%B3n%202012-11-15%2011031704.pdf#page=15), [USCIS I-134A, field 2.8](https://mobile.reginfo.gov/public/do/DownloadDocument?objectID=137169801), [receiving specification, p. 12](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED** for a separate eight-digit ordinary series, a prefix allocation,
a national checksum, removable punctuation, complete pre-2011 or later biometric
coverage and the exact effect of a reissue on its serial. The Canadian IRB's
2026 investigation describes later SAIME books, renewal and changes to extensions
and identifies its 2025 illustration as a cover. It supplies no later visual
serial grammar. A nine-digit result can match unissued numbers or other personal
identifiers. Other genuine books may lie outside the supported family. No
holder-level check was made. String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence. [Canadian IRB, VEN202520.E](https://irb-cisr.gc.ca/en/country-information/rir/Pages/index.aspx?doc=459099).

<a id="ve-rif-provenance"></a>

## Venezuelan Registro Único de Información Fiscal

`ve.rif` · `Stdnum\VE\Rif`

A holder-class letter, eight digits and a terminal decimal control, compact or in documented hyphenated form.

**PARTIAL.** SENIAT assigns this identifier in the national taxpayer register. Article 4 of the reprinted 2026 administrative rule identifies the RIF number as permanent and personal to the registered subject. A person may be registered using a cédula or a passport. The number also identifies legal entities, state bodies and communal organisations. The tax identifier has its own prefix and verifier. [Gaceta Oficial 43.435 of 12 August 2026, SNAT/2026/00080](https://www.gacetaoficial.gob.ve/storage/2026/43435-2026-08-12-ORDINARIA.pdf), [2013 predecessor, Gaceta Oficial 40.214](https://www.cidtct.uc.edu.ve/wp-content/uploads/2025/05/Providencia-Mediante-la-Cual-se-Regula-el-RIF.pdf)

- **Field, width and spelling.** **SOURCED.** SENIAT's IVA technical manual identifies the field as “RIF_Contribuyente: Alfanumérico de 10 caracteres”. Section 3.3.1 identifies the prefix, “Segunda a la novena posición: número” and “Décima posición: dígito verificador”. Section 3.3 requires compact input. SENIAT's own registration in the header of its TXT instructions shows the one-eight-one hyphenated display. Accept either complete spelling, fold ASCII input letters to uppercase and preserve all nine digits. Personal document numbers are right-aligned and left-padded in this field. Omitting a zero would change its width. Spaces and partial hyphenation may hide incomplete fields. [SENIAT manual 70.20.90.019 v2.5, §§3.2–3.3.1, reproduced pages 8, 11, 14–15][source-1], [SENIAT TXT format instructions, header](https://docs.erpya.com/assets/img/docs/lve/procedures/consigment-management/consignment-sales/withholding-declaration-cxp/Formato_TXT_IVA.pdf).

- **Qualified classes.** **SOURCED.** The manual identifies V for Venezuelans with a cédula, E for foreigners with a cédula, P for the passport route, J for legal entities and G for government. In August 2015 the revenue superintendent announced the first C RIF for the communal programme. The six letters form the supported profile. For detection, V/E/P add the Person facet and J adds the Company facet for the legal-person branch. G and C contribute Tax alone. The number identifies the registered branch without proving a current legal status. A later, independently documented class would require an addition. [SENIAT technical manual, §3.3.1][source-1], [superintendent's first C announcement](https://twitter.com/jdavidcabello/status/632634775153569792), [SENIAT on communal organisations](https://twitter.com/SENIAT_Oficial/status/632637653087817729).

- **Verifier.** **SOURCED** as a decimal MOD11 control in the historical manual. **UNSOURCED** for a complete rejecting equation across the supported classes (`ve-rif-control`). The manual, 2013 regulation, 2015 announcement and 2026 reform do not establish the class coefficients and all residual cases. Every terminal digit passes, including wrong controls. [SENIAT technical manual, §3.3.1][source-1].

- **Allocation and validity.** **UNSOURCED** for rejecting unassigned eight-digit bodies by class or period (`ve-rif-allocation`). The manual describes distinct sources of the body. Neither the older three-year certificate validity nor its removal from the August 2026 reprint changes the canonical identifier. No expiry, registration or status check is performed. [2013 rule, arts. 4, 9–10](https://www.cidtct.uc.edu.ve/wp-content/uploads/2025/05/Providencia-Mediante-la-Cual-se-Regula-el-RIF.pdf), [2026 rule, arts. 4 and 9](https://www.gacetaoficial.gob.ve/storage/2026/43435-2026-08-12-ORDINARIA.pdf).

The manual labels V000000000 as a service test input and illustrates J000000000 as a file format. That evidence supplies a fixture. It does not qualify a transferable test series or forward construction for natural persons, government, companies or communes. No holder lookup was made. Issuance and population-wide historical exceptions remain open. String conversion and JSON return canonical text. Select the masked format for display.

**Native generation.**

J-class Venezuelan legal-entity RIF with eight decimal body positions and an opaque decimal control. After J draw 0–99999999 padded to eight places, then 0–9. The library chooses the serial and final digit. No class coefficients, assigned entity, or operational test input is used. [Synthetic fixture policy and collision limits](../development/architecture.md#deterministic-generation-and-time)

<a id="ve-zona-postal-provenance"></a>

## Venezuelan zona postal

`ve.zona_postal` · `Stdnum\VE\ZonaPostal`

`ve.zona_postal` represents the Venezuelan zona postal.

Ministerial Resolution 133, Gaceta Oficial 39.797 (10 November 2011), art. 3(19), defines the **Zona Postal** as a delivery-zone code “constituido por cuatro dígitos”. The address provisions distinguish the operating zona postal from a prospective geographic Código Postal. The May 2019 UPU sheet names the international field “Postcode”, requires four digits following the locality, and illustrates 1010 in Caracas, 3028 in Sanare and 8011 in Santa Elena de Guairén. Four contiguous ASCII digits are **SOURCED** for the deployed delivery zone. [Official Gazette 39797 postal address standard, public facsimile](https://vendata.org/gacetas/2011/11/39797_10-11-2011.pdf) · [UPU country addressing sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/venEn.pdf)

The estado abbreviation, a post-office box number and the carrier route can appear elsewhere on an address. None supplies a suffix or state-specific validation table for the four digits. The selector does not identify a subsequent geographic system or convert between the two identities. The Faker draws 1000–1099, restricting generation to the Caracas prefix illustrated by the UPU. Assignment and delivery are unchecked.

[source-1]: https://es.slideshare.net/slideshow/instructivotecnicoretencionesivaactualizado1/35841372
