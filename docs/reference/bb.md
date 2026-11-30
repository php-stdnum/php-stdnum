# Barbados

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Barbadian ordinary passport number](#bb-passport-qualification)
- [Barbadian postal code](#bb-postal-code-provenance)
- [Barbados taxpayer identification number](#bb-tin-provenance)

<a id="bb-passport-qualification"></a>

## Barbadian ordinary passport number

**BLOCKED for validation and generation.** The issuing authority identifies
the printed passport-number field on page two. A documented R series and a
dated R-prefixed number provide leads for a historical profile. The available
material does not qualify the suffix positions for an identified ordinary edition.

**SOURCED for the issuer, field and document classes.** The Immigration
Department in Bridgetown issues ordinary, official and diplomatic passports.
Consulates accept applications. The Department also distinguishes emergency
documents. Its machine-readable passport page and Form A separate the renewed
document, application and national registration details. In October 2020 the
Department explicitly listed the “passport number” among the items on the
biodata page of the ePassport. The discontinued description page was page 30.
The redesigned book introduced in December 2022 coexisted with older books,
and the Minister announced the end of the separate businessman's passport.
[Foreign Ministry consular guidance](https://www.foreign.gov.bb/services/consular-services/), [Immigration Department requirements](https://immigration.gov.bb/pages/requirements.aspx), [Form A](https://immigration.gov.bb/documents/formA_online.pdf), [Government Information Service, 14 October 2020](https://gisbarbados.gov.bb/blog/description-page-not-bio-data-removed-from-passport/), [Government announcement of the redesign](https://www.gov.bb/news_article.php?id=150).

**CORROBORATED for historical R-series use only.** A U.S. Treasury notice
dated 7 May 2014 identifies two Barbados passport numbers, one numeric and
one beginning with R followed by six digits. It gives neither the class nor
the edition. IDnow's document catalogue distinguishes 2010 and 2016 R-series
books from the F-series official book. Its rows give document names without a
positional rule for the assigned number. The two sources do not tie six
variable suffix positions to a particular ordinary book. No holder number
is reproduced here. [Treasury notice](https://ofac.treasury.gov/recent-actions/20140507), [IDnow 23.11.0, rows BRB_P_4275 and BRB_P_5376](https://idnow.io/wp-content/uploads/IDCheck.io-Document-Coverage-Release-23.11.0-PUBLIC.pdf).

**UNSOURCED for any bounded serial.** The TSA candidate guide uses a
fictional Barbados page to explain where to find data in passports from any
country. Its illustration of a two-letter field followed by digits is
insufficient evidence of an allocation. Danske Bank's six-to-eleven-character
input is shared by many jurisdictions and specifies no ordinary R-family
width. Neither source qualifies a checksum, leading-zero or case policy,
separators, handwritten generations or a constructive subset. A one-letter
and six-digit guess could exclude genuine books and admit identifiers
outside any ordinary series. Reopen with an ordinary-edition specification
or independently corroborated field and suffix evidence. No holder-level
lookup or issuance test was performed. [TSA candidate guide, p. 32](https://fts.tsa.dhs.gov/home/CandidateGuide.pdf#page=32), [bank receiving format, p. 1](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**Open questions**

**SOURCE_BLOCKED.** The Bridgetown issuer still records three classes. Its ePassport notice locates the passport number on the biodata page. Neither the redesign nor the dated R-series evidence ties six variable positions to an ordinary model. [Barbados Foreign Ministry](https://www.foreign.gov.bb/services/consular-services/)

stdnum-js 1.16.0 accepts the complete cleaned field matching `[A-Z][0-9]{6}`. The module calls its letter/six-digit rule a guess and cites Immigration and Wikipedia. It tests A and B initials with six digits. The unchanged specs in 1.16.0 and 1.17.5 contain 2 positive and 4 negative validation cases and one formatting case. No fixture identifies an issued class or generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/bb/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/bb/passport.spec.ts) · [Comparison normalization, checksum and Python coverage](travel-and-post.md#national-passport-numbers)

**Reopen on new evidence only.** An ordinary R-series specification or independent examination linking suffix width to the 2010, 2016 or redesigned book. Validation and native generation remain blocked.

<a id="bb-postal-code-provenance"></a>

## Barbadian postal code

`bb.postal_code` · `Stdnum\BB\PostalCode`

`bb.postal_code` identifies the national postal-routing field. The UPU’s “Postcode type and position” specifies “5 digits after the locality name and preceded by ‘BB’”. It illustrates BB26028 and BB24000. Barbados Postal Service uses BB11000 for its General Post Office. The Government Information Service describes an updated postcode that appends the building ID without its parish letter and gives BB23020-24OK5. [UPU, November 2014](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/brbEn.pdf) · [Barbados Postal Service, GPO address](https://bps.gov.bb/contact-us/) · [Barbados Government Information Service, BBID and postcode](https://gisbarbados.gov.bb/blog/why-use-the-bbid/) · [Lands and Surveys, building ID, slide 8](https://ggim.un.org/meetings/2024/Fifth-EG-LAM/documents/2.1_Leandre_Murrel-Forde.pdf)

**SOURCED** for the following structural domain. BB followed immediately by five ASCII digits. ASCII lowercase prefix normalizes to uppercase. Canonical text preserves every position. Bounded to the conventional postal field. The property-level suffix and the standalone Barbados Building Identifier require separate qualification of their positional domains. Neither is generated. The BB prefix is retained for storage and there is no parish or street lookup.

**Generation.** Generate BB26000–BB26099, a structural subset of the dispatch prefix exemplified by the UPU. One inclusive seeded draw is independent of the clock. A generated value can coincide with an assigned code. Assignment, address matching and deliverability are unchecked.

<a id="bb-tin-provenance"></a>

## Barbados taxpayer identification number

`bb.tin` · `Stdnum\BB\Tin`

**PARTIAL.** The Barbados Revenue Authority (BRA) assigns the Taxpayer Identification Number in TAMIS when a person or entity registers. BRA states that upon registration “they will receive a unique 13-digit Taxpayer Identification Number (TIN)”. The same identifier applies to employees, sole traders, companies and other entities. Tax is primary, with Company and Person facets. [BRA registration instructions][source-1]

- **Width, prefix and presentation.** **SOURCED.** Barbados' jurisdiction submission §II states “Each TIN starts with the number ‘1’.” It specifies thirteen digits and excludes letters, symbols and separators. The canonical string retains all twelve digits after the leading 1. BRA illustrates a matching TIN in step 10 of its registration guidance. [Barbados jurisdiction submission](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/barbados-tin.pdf) · [BRA registration instructions][source-1].

- **Period and related fields.** **SOURCED.** TAMIS began in June 2018. The National Registration Number previously used by an individual for tax purposes is a separate identification document. A TAMIS reference beginning with REG records a pending application. The TIN is issued after approval. Neither field enters this grammar. [BRA TAMIS overview](https://bra.gov.bb/Help/TAMIS) · [BRA transition guidance](https://bra.gov.bb/File/Registering-for-a-Tax-Identificati) · [BRA application guidance, step 10][source-1].

- **Control and generation.** **SOURCED** that the system generates the number randomly. **UNSOURCED** for any rejecting arithmetic, additional series limits or reserved fictional range in the submission and BRA instructions. Transpositions and unassigned strings of the documented shape can pass.

The tests use synthetic decimal values and the issuer's illustrative pending-application reference. The number can identify a natural person. Default formatting, string conversion and JSON return canonical text. Select the masked format for display. Debug output redacts the number. Typed framework fields support editing and persistence. No taxpayer existence check was performed.

The LEXICAL_ONLY Faker uses the TAMIS-era fixed 1 and twelve further decimal positions in two six-digit draws. Local draws exercise the documented BRA field without reproducing TAMIS registration or promising its distribution. A pending application reference and the earlier personal identifier remain separate.

[source-1]: https://www.bra.gov.bb/Popular-Topics/Registration/Register-for-Taxpayer-Identificati
