# Liechtenstein

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="li-passport-provenance"></a>

## Liechtenstein passport numbers: historical receiving representation

`li.passport` · `Stdnum\LI\Passport`

Coverage is **PARTIAL**, FORMAT_ONLY historical official receiving
representation: `[A-Z][0-9]{5}`. `Stdnum\LI\Passport` requires exactly six ASCII
characters, one uppercase Latin letter followed by five decimal digits. The
combined representation is **CORROBORATED**, not a claim of exhaustive issuer
allocation. Significant zeros are retained. There is no implicit whitespace,
case or Unicode normalization, compulsory R prefix or national checksum.

This contract does **not** establish complete coverage of the new ordinary
passport introduced on **3 February 2026**. Matching values are parsed without
inferring an issue date, physical generation or passport class. Valid passports
outside the documented receiving subset may be refused. The independently
supported LEXICAL_ONLY Faker constructs illustrative `R` followed by five
independent decimal draws. It supplies neither reserved numbers nor an
assignment/nonassignment guarantee.

Public official material was inspected on 17 November 2026. No passport-holder
dataset, personal existence submission or document-status query was used.

1. **Identifier identity and historical envelope — CORROBORATED
   (`li-passport-historical-receiving-envelope`).** ESMA's
   [Questions and Answers on MiFIR data reporting, 31 March 2023](https://www.esma.europa.eu/sites/default/files/library/esma70-1861941480-56_qas_mifir_data_reporting.pdf),
   printed page 63 / PDF page 62, labels Liechtenstein's entry **“National Passport
   Number”** and states **“The Code is a combination of 1 letter and 5 numbers.
   For example R00536”**. The separate identity-card entry and Icelandic
   kennitala entry do not source this contract. The displayed example supports
   letter-first ordering and preservation of two leading numeric zeros. Exact
   uppercase ASCII is the bounded receiving representation. ESMA is a public
   financial regulator, not the passport issuer; its receiving description is
   therefore not promoted to a SOURCED national issuance rule. The original
   PDF was acquired, 1,320,571 bytes, SHA-256
   `08944d60aa7c3ab3b820fbec05a640dc4c095293b87ab44730ef713ec90ac8ab`
   (acquisition digest is checked against the concise source receipt).

2. **Historical ordinary generation and February 2026 transition — SOURCED
   for dates/identity, not grammar.**
   [PRADO LIE-AO-02001](https://www.consilium.europa.eu/prado/en/LIE-AO-02001/index.html)
   identifies the ordinary citizen e-passport first issued approximately
   26 October 2006. Its public descriptive text does not establish exhaustive
   serial allocations. The Migration and Passport Office's
   [12 January 2026 introduction notice](https://www.llv.li/en/news/new-passport-from-beginning-of-february-2026-1)
   announces availability from 3 February 2026 and retention of old passports
   until their individual expiry. It separately discusses revised special
   passport classes. [PRADO LIE-AO-03001](https://www.consilium.europa.eu/prado/en/LIE-AO-03001/index.html)
   independently identifies the new ordinary citizen document and that exact
   first-issue date. Its inspected text has numbering feature headings, but
   no character grammar. Neither `02001` nor `03001` is a passport serial;
   both are PRADO document-version identifiers. No numbered heading, cover
   photograph, or MRZ check digit is imported as a national-number rule.

3. **Current allocation/history/class gap — UNSOURCED
   (`li-passport-current-allocation-history`).** Issuer numbering instructions,
   exact contemporary positions/alphabets, known series exceptions, complete
   earlier archival forms and exceptional document classes remain unqualified.
   Searches covered the APA passport/data guidance and 2026 announcement,
   historical/current PRADO ordinary records, and the official ESMA receiving
   description. No claim that an unpublished rule cannot exist follows from
   this bounded search. The envelope accepts 2,600,000 strings, including
   letters other than the example R and all-zero numeric tails. Their
   issuance is unknown: this is explicit false-positive exposure against an
   unqualified allocation scheme. No I/O exclusion, nonzero serial minimum,
   issuance interval, checksum or all-generations guarantee is invented.
   Current-generation and out-of-subset valid numbers present an explicit
   false-negative risk. Lexical overlap cannot identify the physical class.

4. **Generation.** The published illustration `R00536` supports a fixed R followed by five decimal positions. The lexical generator draws those five digits. Seed 42 produces `R64861` independently of the clock.

5. **Privacy and open reality risk.** String conversion and JSON return canonical text. Select the masked format for display. Syntax proves no issuance,
   authenticity, ownership, uniqueness, holder identity, status, expiry or
   travel eligibility. There is no personal issued-population existence oracle
   in this work; the missing reality test remains an open risk for each
   rejecting lexical rule. A public specimen does not establish zero false
   negatives. Complete 2026 and historical class allocations remain open.

<a id="li-peid-provenance"></a>

## Liechtenstein PEID

`li.peid` · `Stdnum\LI\Peid`

**PARTIAL.** The Zentrales Personenregistergesetz, LGBl. 2022 No. 219, art. 3(g–h), calls this the “persönliche Identifikationsnummer (PEID)”. Article 7 assigns one to each registered subject, allows additional numbers for enterprises and permits use for identification in dealings with authorities. Liechtenstein's jurisdiction submission calls it the “Personenidentifikationsnummer” and identifies it as the TIN for individuals and entities. Article 6 of the e-government regulation makes having a PEID a prerequisite for eID issuance. The PEID, the credential and the document serial are distinct. [ZPRG, arts. 3, 7–9](https://www.gesetze.li/konso/pdf/2022219000?version=1), [Liechtenstein TIN submission, §§I–III](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/liechtenstein-tin.pdf), [E-GovV, art. 6](https://www.gesetze.li/konso/pdf/2020459000?version=13)

- **Width, zeros and spelling.** **SOURCED.** The jurisdiction says it is “up to twelve digits long and consists exclusively of numerals” and explains that initial zeroes “might be omitted”. Four and seven digits are examples of shorter presentations. The illustrated residence permit, issued in 2011, shows a nine-digit PEID separately from the permit serial and MRZ. Accept one to twelve ASCII digits and preserve the submitted spelling. Thus padded and unpadded strings may denote the same assignment even though their explicit text differs. The complete punctuated business register number is outside this contract. The April 2026 Amt für Justiz newsletter illustrates deriving a company's PEID by omitting the FL prefix, initial zeros, punctuation and trailing register check digit. This example does not set a minimum or seven-digit limit for every PEID. [Liechtenstein TIN submission, §§I–III](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/liechtenstein-tin.pdf), [Amt für Justiz newsletter 1/2026](https://www.llv.li/serviceportal2/amtsstellen/amt-fuer-justiz/newsletter/2026/pdf-llv-aju-newsletter_2026_01.pdf).

- **Sequence and control.** **SOURCED.** Asked specifically about the PEID's construction, the government explains that the system takes the next higher serial on registration. It states that the PEID contains “keine Check-Summe”. The number does not encode the subject's birth date or sex. **UNSOURCED** for any universally forbidden serial, including zero, or current allocation endpoints (`li-peid-allocation`). The lexical test admits an unassigned sequence. Earlier assignment bounds and exceptional recodings remain open. [Government response BuA 49/2022, p. 25, art. 3(h)](https://bua.regierung.li/bua/Services/pdf/bua2022_049.pdf?a=1&nr=49&year=2022).

A generator cannot reproduce the next register state from the supplied text. No reserved fictional range was established. The independent fixtures exercise widths, significant textual zeros and rejection boundaries without searching for any person or business. No existence oracle was used. Local parsing cannot establish assignment or identity. String conversion and JSON return canonical text. Select the masked format for display.

The LEXICAL_ONLY Faker draws a positive seven-digit PEID spelling from 1000000 through 9999999. The jurisdiction names seven digits as one printed width, and the government confirms that the sequence has no checksum. A local fixture cannot establish the next register assignment or a subject’s identity.
