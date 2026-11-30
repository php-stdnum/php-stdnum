# Monaco

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="mc-passport-qualification"></a>

## Monégasque ordinary passport numbering remains source-blocked

Recorded, 2026-11-17: **BLOCKED**. No national Monaco passport validator or
Faker is registered. Neither one letter plus six digits, two letters plus
six digits, nor two letters plus seven digits is independently qualified
for the requested ordinary generations. This records a bounded source gap,
not a claim that Monaco has no numbering specification.

1. **Issuer identity, no obtained formation rule.**
   [Sovereign Ordinance 16.584 of 22 December 2004](https://legimonaco.mc/tnc/ordonnance/2004/12-22-16.584/)
   governs the issue of passports to Monégasque nationals. Article 4 says
   the passport includes “le numéro du document”, separately from holder
   data, authority and dates. Its obtained consolidated text, including
   the 2017 amendment and the 2021 changes, does not state a number length,
   alphabet, prefix, zero policy or national checksum. The acquired HTML
   has **28,934 bytes**, SHA-256
   `02aaf984da82f912d762224ffa43d99b33f8cbf078f5005ac70910a8d20a51f8`.
   The legislation qualifies document identity, not an invented grammar.

2. **Requested PRADO generations investigated separately.**
   [MCO-AO-01001](https://www.consilium.europa.eu/prado/en/MCO-AO-01001/index.html)
   names the ordinary PASSEPORT first issued **26 October 2005**.
   [MCO-AO-02001](https://www.consilium.europa.eu/prado/en/MCO-AO-02001/index.html)
   separately names the ordinary PASSEPORT first issued **1 March 2021**.
   Their obtained descriptive text identifies the document and security
   features without an actual numbering-composition rule. `01001`, `02001`
   and the complete PRADO reference codes are document-identification
   metadata. They are not holder passport numbers. Service/diplomatic
   records are distinct and cannot supply ordinary-number formation.
   No unseen specimen image is asserted as an exhaustive allocation rule.

3. **Conflicting secondary candidates are not qualifications.** The acquired
   [Danske Bank national identifier receiving list](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf)
   labels “Monaco Passport Number” and prints “7 digits: X999999”. This
   conflicts internally between its literal digit label and its apparent
   letter-placeholder representation; no exact issuer alphabet or ordinary
   generation is identified. The PDF has **335,327 bytes**, SHA-256
   `ad7be0359b8ffc60e9c4c9368c14b54a362d81aaf161ddd663863689746263a2`.
   The independently acquired [ESMA MiFIR Q&A, 31 March 2023](https://www.esma.europa.eu/sites/default/files/library/esma70-1861941480-56_qas_mifir_data_reporting.pdf)
   contains no Monaco entry in its actual extracted text, so the earlier
   Liechtenstein receiving qualification cannot be transferred to Monaco.

Library/oracle LL-six assertions and an unsupported web LL-seven claim
   do not repair the missing issuer or independent official formation
   statement. A selected specimen could witness one value, but cannot
   choose the full alphabet, mandatory positions, allocated prefixes,
   significant-zero policy or applicability to both generations. No such
   candidate is enforced or used to fabricate Faker output.

4. **Open work and boundaries.** Searches covered the official passport
   ordinance, Journal de Monaco passport-management material, ordinary
   PRADO 2005/2021 records and independent receiving descriptions. No
   assertion that a rule is globally unpublished follows. Required future
   evidence is an independently identified ordinary passport-number
   construction statement, its generation/class applicability and a
   separately qualified Faker domain. No checksum is imported from MRZ.
   No holder dataset, document-status query, personal existence submission
   or issuer contact was used. A future rejecting rule would still require
   the personal issued-population reality gap to be recorded explicitly.
   Syntax alone could never establish authenticity, issuance, assignment,
   uniqueness, holder identity, status, expiry or travel eligibility.

**Open questions**

**SOURCE_BLOCKED.** The consolidated ordinance Article 4 names the document number. The 2005 and 2021 PRADO editions identify ordinary books. The lost/replacement procedure does not reconcile the bank’s one-letter example with the library’s two-letter mask. [Sovereign ordinance](https://legimonaco.mc/tnc/ordonnance/2004/12-22-16.584/) · [PRADO 2021 edition](https://www.consilium.europa.eu/prado/en/MCO-AO-02001/index.html)

stdnum-js 1.16.0 accepts the complete cleaned field matching `[A-Z]{2}[0-9]{6}`. The module cites PRADO, Wikipedia and Passport Index. Its tests exercise AB and MC plus six digits and reject a one-letter example. The sources do not assign either pair or prescribe its width. The unchanged specs in 1.16.0 and 1.17.5 contain 2 positive and 4 negative validation cases and one formatting case. No fixture identifies an issued class or generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/mc/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/mc/passport.spec.ts) · [Comparison normalization, checksum and Python coverage](travel-and-post.md#national-passport-numbers)

**Reopen on new evidence only.** A Service des Passeports or examiner rule identifying the visual width and variable positions of a named model. Validation and native generation remain blocked.
