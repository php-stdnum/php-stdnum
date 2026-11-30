# Cuba

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Cuban ordinary passport number](#cu-passport-provenance)
- [Cuban permanent identity number](#cu-ni-provenance)
- [Cuban postcode](#cu-codigo-postal-provenance)

<a id="cu-passport-provenance"></a>

## Cuban ordinary passport number

`cu.passport` · `Stdnum\CU\Passport`

**PARTIAL / FORMAT_ONLY.** One uppercase ASCII letter and six ASCII digits,
including leading zeros. The **LEXICAL_ONLY** Faker uses the demonstrated
B series and six decimal draws.

**SOURCED for authority, document class and reforms.** The 2026 Migration Law
names the Interior Ministry’s Dirección de Identificación, Migración,
Extranjería y Ciudadanía in art. 144. Articles 145–151 distinguish diplomatic,
official, ordinary and other travel documents. Article 150 describes the
“Pasaporte Corriente” issued to citizens for private affairs. Offices and
consulates receive applications. Decree 91 of 2023 had already changed
validity and extensions for ordinary passports. Neither measure supplies new
serial positions. [Gaceta Oficial, 5 May 2026, arts. 144–151](https://www.cibercuba.com/s/gacetaoficial/pdf/goc-2026-o39.pdf), [Decree 91, Gaceta Oficial of 30 June 2023](https://www.cibercuba.com/s/gacetaoficial/pdf/goc-2023-ex48_0.pdf).

**CORROBORATED for the printed seven-position number**
(`cu-passport-letter-decimal-envelope`). PRADO describes the blue ordinary
book as probably first issued in 2001. The biodata page identifies type P,
country CUB and “PASAPORTE No. / PASSPORT NO.”, where the illustration uses C
and six zeros. That placeholder alone establishes no assigned sequence.
California’s Department of Social Services illustrates a separate Cuban
passport issued in December 2006 alongside a consular foil. The passport and
foil independently label the same B-series number, with a leading zero in
the six-digit suffix. The foil’s own control number differs. Neither the
printed document type nor the MRZ padding and check digit belongs to the
passport number. The holder number is omitted from public fixtures.
[PRADO CUB-AO-01001](https://www.consilium.europa.eu/prado/en/CUB-AO-01001/index.html), [biodata page](https://web.archive.org/web/20190330050016id_/https://www.consilium.europa.eu/prado/images/223995.JPG), [California DSS, I-102-10, attachment p. 55](https://cdss.ca.gov/lettersnotices/entres/getinfo/acin/2010/I-102_10.pdf).

The USCIS country-specific passport field requests a seven-character number
“beginning with 1 letter followed by 6 digits”. Danske Bank independently
specifies “Cuban Passport Number” and `X999999`. Together with the labelled
ordinary pages these descriptions support the lexical envelope and a
**CORROBORATED** fixed-B constructive subset. Fixtures vary each position,
including the boundaries outside the two character classes, without using a
holder or application record. [USCIS Form I-134A, field 2.8](https://mobile.reginfo.gov/public/do/DownloadDocument?objectID=137169801), [bank template, p. 3](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED** for exhaustive series allocation, pre-2001 and later editions,
a national check digit, internal production numbering or removable separators.
The format can admit unallocated letters and serials and exclude genuine
unqualified editions. A match cannot identify a holder or establish issuance,
uniqueness or travel eligibility. No population-level check was available.
String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence.

<a id="cu-ni-provenance"></a>

## Cuban permanent identity number

`cu.ni` · `Stdnum\CU\Ni`

Eleven compact decimal digits in the ordinary permanent identity number. Preserve leading zeros.

**PARTIAL.** Cuba's Law 180/2025, art. 10(1), identifies the “número de identidad permanente” and names the Registro de Identidad y Domicilio of the Ministerio del Interior as the issuing register at birth or upon obtaining residence. ONAT Resolution 162/2025 §VI equates the *structure* of the domestic natural-person NIT with the permanent identity number. Section IV defines the separate legal-person NIT and its control digit. The tax facet covers the natural-person field. The identity number persists across card renewals and differs from a particular physical document's serial or passport number. [Law 180/2025, art. 10, Gaceta Oficial 26/2026][source-1], [ONAT Resolution 162/2025, §§IV–VI, Gaceta Oficial 97/2025, p. 1456, reproduced issue](https://www.directoriocubano.info/wp-content/uploads/2025/12/goc-2025-o97_0.pdf)

- **Ordinary spelling.** **CORROBORATED** (`cu-ni-width`). The Spanish consulate in Havana asks for “los once (11) dígitos del carné de identidad cubano” in the post-March-2025 DICIREG procedure. The 2016 DIIE officers' interview and the illustrated Cuban NI field document the same width. Law 180 identifies the permanent number without specifying a format for each class. Accept eleven compact ASCII digits and preserve every zero. An exceptional number or other historical representation can fall outside that scope. [Consulate procedure](https://www.exteriores.gob.es/Consulados/lahabana/es/ServiciosConsulares/Paginas/index.aspx?scca=Pasaportes%2By%2Botros%2Bdocumentos&scco=Cuba&scd=166&scs=Pasaportes%2B-%2BRequisitos%2By%2Bprocedimiento%2Bpara%2Bobtenerlo), [DIIE officers' first-hand account](https://postdataclub.github.io/issues/201609/es-usted-unico-en-cuba.html).

- **Date, century and historical assignment.** **CORROBORATED** as a description of ordinary cases. The diagram accompanying the officers' interview shows YYMMDD, a seventh position indicating a century (9 for the nineteenth, 0–5 for the twentieth, 6–8 for the twenty-first), two variable positions and a tenth position associated with sex. Officer Morales recalls manual allocation from preprinted lists by date and sex, duplicate books, historical misassignment and later corrections. **UNSOURCED** for an all-class calendar or century rejection, sex inference, terminal arithmetic or date/serial consistency check (`cu-ni-components`). An impossible date or wrong final digit can pass. No demographic metadata is exposed. [DIIE account and accompanying diagram](https://postdataclub.github.io/issues/201609/es-usted-unico-en-cuba.html), [Law 180, art. 10][source-1].

- **Exceptions.** **SOURCED.** Under art. 10(2) the identity register creates a unique number or code for coinciding identity numbers. Under (3–4) the civil register can assign other unique codes for registrations predating the 1971 identity law, nonresident foreigners with registrable events and cases where a MININT identity number is unavailable. These provisions do not establish the same eleven-digit grammar or calendar components for all these codes. A civil record, provisional document, residence status or holder's identity cannot be determined from local syntax. [Law 180/2025, art. 10(2–4)][source-1].

The fixtures are synthetic. No holder or population lookup validated the treatment of corrected or exceptional records. A qualified allocation algorithm or reserved fixture domain was not established. String conversion and JSON return canonical text. Select the masked format for display.

**Native generation.**

Ordinary Cuban identity-number layout for February 2004, YYMMDD, century indicator 6, two variable positions, tenth digit 0 and an opaque final digit. Draw a February day, two digits as 0–99 padded to two places, and 0–9 for the ending. The written reference day caps the February day and a reference before February 1 is refused before seeding. The library fixes 6 and the tenth digit 0. No holder characteristics, complete terminal calculation or exceptional historical allocation are implied. [Synthetic fixture policy and collision limits](../development/architecture.md#deterministic-generation-and-time)

<a id="cu-codigo-postal-provenance"></a>

## Cuban postcode

`cu.codigo_postal` · `Stdnum\CU\CodigoPostal`

`cu.codigo_postal` qualifies the Cuban postcode field. Resolution 31/2022 names the “Código Postal Cubano” and approves the arrangement in its sole annex. The five-position diagram on printed p. 1305 identifies province/office and delivery divisions. The table assigns 10–19 to La Habana and marks 00–09 and 45–49 as reserve. Article Five provides for proposals to use reserves. The UPU postal line prefixes the field with CP, giving CP 10600 and CP 10300. Habana 6 on a separate line is a postal zone. [Cuban Official Gazette 49, 10 May 2022, pp. 1303–1305, archived original](https://www.directoriocubano.com/wp-content/uploads/dc-gaceta/archive/pdf/2022/05/ordinaria/049/gaceta.pdf) · [UPU Cuba, September 2004](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/cubEn.pdf)

**SOURCED.** Canonical text is five ASCII digits. On a postal line, the letters CP and one space precede it. Parsing also accepts lowercase ASCII cp. Office changes, historic province boundaries, reserves, large users and actual allocations remain outside lexical validation. Reserve prefixes can therefore match structurally.

**Generation.** One inclusive draw in 10000–19999 supplies a lexical Habana code under the 2022 province allocation. The office and carrier sectors are synthetic.

[source-1]: https://www.gacetaoficial.gob.cu/sites/default/files/goc-2026-o26.pdf
