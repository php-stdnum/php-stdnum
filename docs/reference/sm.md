# San Marino

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="sm-coe-provenance"></a>

## San Marino Codice Operatore Economico

`sm.coe` · `Stdnum\SM\Coe`

**PARTIAL · two-example Faker.** Article 1(1)(h) of Delegated Decree 50/2024 defines “Codice operatore economico: è un codice numerico preceduto dal prefisso SM”. Article 7 provides for allocation to qualifying natural and legal persons requesting authorisation. Allocation permits preparatory activities and precedes authorisation to supply services or sell goods. The jurisdiction's earlier tax sheet describes its use for entities, the licence certificate, and the distinct SSI number identifying individuals for social security. A person can also have an economic operator registration in that capacity. [Delegated Decree 50/2024, arts. 1, 6–7](https://www.gov.sm/pub1/GovSM/dam/jcr%3Af70ff445-eaf2-4b00-8f21-2a5bf94073ef/DD050-2024.pdf), [San Marino jurisdiction submission, §§I–III][source-1]

- **Canonical and abbreviated number.** **SOURCED.** San Marino specifies “the TIN is preceded by the letters SM and consists of 5 digits”, with initial zero places omissible. Its electronic invoice instructions independently demonstrate a separate country field and five-place numeric field. The HUB-SM guidance explicitly equates the abbreviated and full numeric forms. Accept one through five ASCII digits with or without uppercase SM. Restore omitted left zeros and the issuer prefix in the canonical value. The COE sequence carries no holder demographics. [Jurisdiction submission, §II][source-1], [Finance Secretariat Documento A, 8 September 2026, §2.1.1](https://www.finanze.sm/pub2/FinanzeSM/dam/jcr%3A99b8a6ab-e50c-4129-88ad-84c98d772768/DOCUMENTO%20A%20.pdf), [HUB-SM FAQ 82](https://www.pa.sm/ticket/kb/faq.php?id=82).

- **Invoice transport.** **SOURCED** within the split country/code representation. HUB-SM accepts a longer Italian invoice code field when it contains only digits and represents the same numeric COE. Its example equates 123, 00123 and 00000000123 and states the receiving field's maximum of 28 characters. Apply the wider limit only to the unprefixed field. Six significant digits or an SM prefix repeated inside the invoice code would lose the documented identity. [HUB-SM FAQ 82, notes 1–2](https://www.pa.sm/ticket/kb/faq.php?id=82).

- **Allocation and historical coverage.** **SOURCED** for a sequential code. **UNSOURCED** for exhaustive sequence endpoints, historic nonstandard widths, or a special exclusion of zero. The lexical contract accepts unallocated sequences and cannot establish an active operator, licence, business or tax registration. Personal-holder existence has no offline test here. A distinct historical or nonstandard edition may require additional qualification. [Jurisdiction submission, §II][source-1], [2024 decree, art. 7](https://www.gov.sm/pub1/GovSM/dam/jcr%3Af70ff445-eaf2-4b00-8f21-2a5bf94073ef/DD050-2024.pdf).

The one-draw Faker samples the two authority formatting examples, 123 in HUB-SM and 01234 in Documento A, in that order. It returns the canonical SM-prefixed, five-place representation and ignores the clock. These examples may coincide with issued registrations. No holder query, assignment or claim of a reserved test range follows. Synthetic and source-attributed fixtures exercise numeric width, padding, alphabet and malformed prefixes. String conversion and JSON return canonical text. Select the masked format for display.

<a id="sm-passport-provenance"></a>

## San Marino ordinary passport numbers: bounded O6 representation

`sm.passport` · `Stdnum\SM\Passport`

**FORMAT_ONLY**:
`sm.passport` / `Stdnum\SM\Passport` accepts exactly `O[0-9]{6}`.
The first character is uppercase ASCII letter **O**, followed by six ASCII
decimal digits, seven characters in total. Significant zeroes remain intact.
Input is exact: no space removal, padding, OCR repair, case conversion or
Unicode folding. This is an ordinary-passport representation scope, without
complete current or historical allocation coverage.

The independently qualified **LEXICAL_ONLY** Faker constructs `O` plus one
inclusive integer draw from `100001..999999`. This is the six-digit progression
construction described below; it establishes no assignment or rollover policy.

**Sources, source identity and generation limits.**

1. **Issuer's ordinary-passport law — SOURCED construction.**
   [Decreto Delegato 4 February 2014 n.12, article 8](https://www.consigliograndeegenerale.sm/on-line/home/lavori-consiliari/consultazione-archivi/documento17063373.html)
   states: “La numerazione dei passaporti ordinari è di sette caratteri, è
   progressiva a partire dal numero O 100001”. Article 7 separately lists the
   series-number field on the biodata page and the optically encoded data
   below it. Article 8 concerns the national booklet number engraved on that
   page and perforated through the booklet. It is neither a PRADO model code
   nor the following ICAO MRZ check digit.

The actual parliament PDF was acquired: 62,684 bytes,
   SHA256 `129497f2fb4d9ead09b7fbb9b3ab5fad8b098f942b94095c6795aafcc7afe7d5`.
   Its page 3 was extracted and visually inspected. The leading glyph is
   capital **O**. The [AGID official copy](https://www.agid.gov.it/sites/default/files/repository_files/allegato-avviso_39-leggesmpassaporto.pdf)
   is 62,689 bytes, SHA256
   `b27f5adaf74c3efc660b92393c13cfc92e771bcf15273c608be7ca0b29cfd060`;
   both actual `pdftotext -layout` extracts are byte-identical. They are the
   same legal-text lineage, not independent authorities. The web tool's
   extraction changed O to zero; no numeric-prefix rule is inferred from it.
   verification was applied to this extraction by reading both actual PDF extracts
   and the rendered page before using the result.

2. **Legal period — SOURCED, distinct dates retained.** The parliament's
   [legislative record](https://www.consigliograndeegenerale.sm/on-line/home/lavori-consiliari/consultazione-archivi/scheda17135336.html)
   records promulgation, publication and entry on 4 February 2014. Article 20(2)
   of the acquired law specifies application from **10 February 2014**, with
   fingerprint implementation separately deferred. The [ratification record](https://www.consigliograndeegenerale.sm/on-line/home/lavori-consiliari/consultazione-archivi/scheda17135361.html)
   records 15 April 2014, without amendments. Article 17 preserves previously
   issued passports to their expiry; article 20 repeals decree 91 of 5 September 2006.
   Repeal does not change numbers issued under the older instrument.

3. **PRADO ordinary generations — CORROBORATED context, incomplete grammar.**
   [SMR-AO-01001](https://www.consilium.europa.eu/prado/en/SMR-AO-01001/index.html)
   records 1 January 2004 approximately;
   [SMR-AO-02001](https://www.consilium.europa.eu/prado/en/SMR-AO-02001/index.html)
   records 12 October 2006 approximately; and
   [SMR-AO-03001](https://www.consilium.europa.eu/prado/en/SMR-AO-03001/index.html)
   records 1 February 2014. These are ordinary national passports. Their web
   text was read. Direct raw current-page acquisition returned 403; no unseen
   PRADO specimen number is treated as evidence. The 2014 PRADO date differs
   from the law's application date and is not silently substituted for it.
   The current entry's external reference `0100000` and model version `03001`
   do not establish the national-number grammar or its first glyph.

4. **Older law and current issuer context — incomplete number qualification.**
   [Law 79 of 16 June 2004](https://www.consigliograndeegenerale.sm/on-line/home/archivio-leggi-decreti-e-regolamenti/documento17023008.html)
   identifies the ordinary passport and delegates its essential technical
   description. The bounded official search did not obtain decree 91/2006's
   numbering rule or an exhaustive 2004 rule. This is an acquisition gap,
   not an assertion that the rules were never published. Current
   [Foreign Affairs guidance](https://www.gov.sm/pub1/EsteriSM/Servizi-per-utenza/Informazioni-per-chi-viaggia.html)
   independently identifies the State Civil Office as ordinary-passport
   issuer; it supplies no additional numbering algorithm.

**Per-rule grades, vectors and Faker.**

The seven-character progressive construction starting `O100001` is **SOURCED**
to article 8. The exact `O[0-9]{6}` representation as an allocation-agnostic
parser is **CORROBORATED** (`sm-passport-ordinary-lexical-envelope`), derived
from that explicit construction; a complete alphabet/rollover or historical
allocation scheme is not asserted. There is one legal-text lineage. No library
oracle or copy of an oracle qualifies the rule. Letters D/S, digit 0 as the
first character, other prefixes and non-ASCII forms lie outside this bounded
scope. The O is not silently converted to zero or vice versa.

The Faker's local draw interval 100001..999999 yields six decimal digits after
literal O, 899,999 construction possibilities. The interval is justified by the
explicit seven-character progressive numbering statement, without claiming an
issued maximum, allocation, exhaustion/rollover behavior or that the finite
seed space reaches every possibility. A null seed retains the established one
global seed draw; explicit seeds use local state; the optional clock is ignored.
No synthetic output is represented as issued, reserved or guaranteed unassigned.

**UNSOURCED residual (`sm-passport-allocation-history`):** complete 2004/2006
numbering, all later allocations/rollovers, special classes and any national
control remain unqualified after the bounded search above. The parser accepts
all 1,000,000 O6 strings, including 100,001 serials below the 2014 start, rather than
transferring that generation's minimum to indistinguishable older values. That
is a deliberate acceptance exposure; it does not label those values allocated.
Other genuine historical or exceptional forms may be refused. No universal
false-negative-freedom claim is made. Diplomatic/service documents are separate
classes; their numbering is not transferred to ordinary passports.

No national checksum is asserted. The MRZ control following the number belongs
to ICAO processing, separately handled by TD3. Parsing cannot establish a
passport generation, nationality, authenticity, issuance, assignment,
nonassignment, uniqueness, holder identity, status, expiry or travel eligibility.
There is no public personal existence oracle or issued-population reality test;
this remains an explicit open risk for rejecting rules.

String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence.

[source-1]: https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/san-marino-tin.pdf
