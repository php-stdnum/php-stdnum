# Qatar

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="qa-passport-provenance"></a>

## Qatar ordinary passport number, eight-digit family

`qa.passport` · `Stdnum\QA\Passport`

**PARTIAL / FORMAT_ONLY, 24 November 2026.** `qa.passport` recognises eight
ASCII decimals, `[0-9]{8}`, preserving leading zeros. The LEXICAL_ONLY Faker
starts with 00 and draws six decimal digits. The parser imposes no prefix.

**Issuer and models.**

Qatar's report to the UN Human Rights Committee, paragraph 165, identifies
the Nationality Department as the authority issuing ordinary Qatari passports
under article 10 of Decree-Law 14/1993. The Interior Ministry's combined
passport and identity-card application separately asks for a personal number
and a file number. Qatar Tourism's 2022 circular lists the passport number,
issuing country and passport type in separate fields. Its three-letter code
requirement applies to the issuing country.
[Qatar's report, CCPR/C/QAT/1](https://docs.un.org/en/CCPR/C/QAT/1),
[Al Meezan, article 10](https://almeezan.qa/LawArticles.aspx?LawArticleID=54054&LawID=3991&language=ar),
[MOI application](https://portal.moi.gov.qa/wps/wcm/connect/8267baa6-2cd6-4bfd-8a12-36b915adbaf3/Passport%2Bor%2BID%2BCard%2BApplication.pdf?MOD=AJPERES),
[tourism circular, fields 9–11](https://www.qatartourism.com/content/dam/qatar-tourism/industry-resources/circulars/Circular-no-6-2022.pdf).

PRADO identifies all three books as ordinary passports issued to Qatari
nationals. Its dates below are catalogue first-issue dates. Each reproduced
biodata page identifies type P, country QAT and eight ASCII digits under the
passport-number label. The eleven-digit personal number and the filler and
check digit after the passport number in the MRZ occupy separate fields.

- **13 June 1999.** The “Passport no.” field has significant leading zeros. Arabic-script digits are printed separately alongside. A separate production marking also appears above the portrait. [PRADO 01001](https://www.consilium.europa.eu/prado/en/QAT-AO-01001/index.html), [biodata image](https://web.archive.org/web/20190330055158id_/https://www.consilium.europa.eu/prado/images/235115.JPG).

- **1 July 2006.** The book marked SPECIMEN shows eight zeros in “Passport N°” and a different personal number. [PRADO 02001](https://www.consilium.europa.eu/prado/en/QAT-AO-02001/index.html), [biodata image](https://web.archive.org/web/20190330055204id_/https://www.consilium.europa.eu/prado/images/234831.JPG).

- **20 April 2008.** The book marked SPECIMEN shows two leading zeros followed by six decimal positions. Its issue date in June 2008 identifies the example within this model. [PRADO 03001](https://www.consilium.europa.eu/prado/en/QAT-AO-03001/index.html), [biodata image](https://web.archive.org/web/20190330055211id_/https://www.consilium.europa.eu/prado/images/234788.JPG).

Qatar's July 2018 public-key handover to ICAO concerns electronic verification.
The Ministry's October 2024 launch concerns digital identity documents.
The ordinary PRADO catalogue reviewed in November 2026 lists the three
models above. These sources supply no additional ordinary numbering series.
[QNA, 2018](https://qna.org.qa/en/news/news-details?date=17%2F07%2F2018&id=qatar-hands-epassport-public-key-to-icao),
[QNA, 2024](https://qna.org.qa/en/news/news-details?date=29%2F10%2F2024&id=0048-minister-of-interior-launches%C2%A0qatar-digital-identity-application),
[ordinary catalogue](https://www.consilium.europa.eu/prado/en/prado-documents/qat/A/O/docs-per-type.html).

**Rules and costs.**

- **Eight ASCII decimals, with zeros preserved.** **CORROBORATED**, `qa-passport-eight-digits`. Danske Bank's input specification explicitly gives “QATAR Qatar Passport Number 8 digits: 99999999” (p. 9). An Interior Ministry employee independently described the national passport as consisting of eight numbers in an April 2019 interview. The interview is a participant's account. The ordinary books establish the field and representation for the three illustrated editions. [Danske Bank](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf), [primary interview, published in *State Building and Conflicting Identities*](https://link.springer.com/chapter/10.1007/978-981-97-9663-2_4).

- **Fixed 00 and six decimal draws.** **CORROBORATED** for lexical generation. The 2008 ordinary specimen supplies the observed beginning independently of the width described by the bank and interview. EU implementing regulation 2021/549 also records eight-digit Qatari passport numbers from 2001 and 2007 with leading zeros. Its records do not specify ordinary class. The generator reproduces no personal data, suffix allocation or issuance schedule. [EU regulation](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:32021R0549).

- **All editions, allocation, prefix and suffix semantics.** **UNSOURCED**, `qa-passport-allocation-history`. Unallocated, nonordinary or unrelated eight-digit strings can match. Other historical or future forms can be refused. The interview provides no operational allocation table. No family, nationality history, naturalisation, holder attribute, checksum or mandatory prefix is inferred.

Offline parsing and generation establish no issuance, nonassignment,
uniqueness, authenticity, identity, status, expiry or travel eligibility.
No personal-population oracle was used. Residency cards, QIDs,
applications, references and MRZ controls carry separate identifiers.
