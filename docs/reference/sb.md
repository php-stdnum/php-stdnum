# Solomon Islands

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="sb-passport-qualification"></a>

## Solomon Islands ordinary passport number

**BLOCKED.** The Solomon Islands Immigration Division issues an ordinary passport. Its published forms identify the assigned number. The examined sources leave its alphabet, position widths and series boundaries unresolved for both the older and electronic books.

**SOURCED for the field and document classes.** The ministry describes applications for an “Ordinary Passport” and distinguishes diplomatic passports, travel identity documents and emergency certificates. Part 10 of the older application has a dedicated “PASSPORT NUMBER ALLOCATION” section with blank lines for the number and allocation date. The later form distinguishes ordinary, official and diplomatic books and labels the previous passport number separately from the application number. Neither form illustrates the assigned positions. [Ministry issuance service](https://commerce.gov.sb/issue-passport-book-to-citizens/), [earlier form, part 10](https://solomons.gov.sb/wp-content/uploads/2024/10/Passport-Application-Form-1.pdf), [later form, p. 1](https://solomons.gov.sb/wp-content/uploads/2024/11/Passport-Application-Form-2.pdf).

**UNSOURCED for an ordinary serial grammar.** The Auditor-General examined electronic and older passport records. Appendix 3 states that case details are provided separately because of their confidentiality. The published audit does not give a class-labelled numbering rule. Danske Bank's “Solomon Islands Passport Number” allows six to eleven characters. This receiving range does not establish a variable alphabet and width for any ordinary edition. A labelled ordinary visual field with independent positional evidence, or an issuing specification for that field, could qualify a bounded profile. [Auditor-General, National Parliament Paper 1 of 2021, §§2.4–2.5 and app. 3](https://www.oag.gov.sb/documents/audits/special-audits/330-special-investigation-into-the-passport-system/file.html), [bank receiving fields](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**No supported syntax or Faker.** Case, significant zeros, separators, normalization and a national checksum remain unqualified. An ICAO MRZ check digit governs a separate field. No existence query was made. There is no registered `sb.passport` contract.

**Open questions**

**SOURCE_BLOCKED.** Immigration’s current service links Issue Passport Books. The application’s “Passport number allocation” remains blank. ID06 directs personal attendance for document scanning. Neither establishes a serial for older or electronic ordinary books. [Solomon Islands Immigration Division](https://commerce.gov.sb/immigration-passports/) · [ID06, p. 71](https://www.id06.se/wp-content/uploads/2022/06/Referenslista-av-Pass-och-Nationella-ID-som-kan-skannas-for-ID06-2.0-kort-ver.10.2.pdf#page=71)

Both JavaScript pins accept the cleaned field matching `[0-9]{7}`. The unchanged specs exercise two numeric positives including leading zeros. The module calls its seven-digit rule a guess and cites Wikipedia and immigration/ePassport services. Those services document application and issuance, without giving the seven-digit rule. No test identifies a class or issuing generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/sb/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/sb/passport.spec.ts) · [Normalization, checksum and Python coverage](../development/research.md#comparing-implementations)

**Open evidence question.** Obtain a printed, assigned ordinary field and corroborated width/alphabet for a named edition. Validation and native generation remain blocked.
