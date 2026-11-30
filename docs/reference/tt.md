# Trinidad and Tobago

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Trinidad and Tobago BIR file number](#tt-bir-provenance)
- [Trinidad and Tobago ordinary passport number](#tt-passport-provenance)
- [Trinidad and Tobago postal code](#tt-postal-code-provenance)

<a id="tt-bir-provenance"></a>

## Trinidad and Tobago BIR file number

`tt.bir` · `Stdnum\TT\Bir`

Ten decimal digits, or a documented seven-digit BIR number left-padded with three zeros.

**PARTIAL.** Under the Income Tax Act, the Board of Inland Revenue assigns the “Board of Inland Revenue file number (B.I.R. file number)” for processing the taxpayer's income tax returns. The jurisdiction response covers individuals, companies, partnerships and other registered taxpayers. Its BIR file number identifies the taxpayer across tax types. The Inland Revenue Division's registration overview calls the individual and company application routes Individual Income Tax File Number and Company File Number. It also lists PAYE and VAT registration. The payroll data specification uses separate fields for the employer's BIR file number and its PAYE account. A VAT registration or account identifier requires its own context. Tax is primary, with Company and Person facets. [Trinidad and Tobago jurisdiction response, §I][source-1] · [IRD registration overview](https://www.ird.gov.tt/BIR_number) · [IRD payroll field table, items 2–4][source-2]

- **Canonical width.** **SOURCED.** In §II, “The BIR Number consists ten (10) numerals.” The IRD specifies ten contiguous digits in both employer and employee BIR fields and requires significant leading zeros. The adjacent twelve-character employer PAYE account starts with `PYE-`. The canonical parser accepts ten ASCII digits. [Jurisdiction response, §II][source-1] · [IRD payroll file guide][source-2].

- **Shorter presentation.** **SOURCED** for seven digits. The IRD expressly directs left-padding seven-digit BIR numbers with zeros in payroll files. Its e-Tax FAQ gives the example `1234567` → `0001234567`. The validator returns the ten-digit canonical form for either input. The FAQ discusses shorter numbers in general, without an exhaustive list of original widths. Seven is the only shorter issuance width verified. Other short forms or local written separators remain possible false negatives. [IRD e-Tax FAQ](https://www.ird.gov.tt/etax/view-account-status/faqs-2) · [IRD payroll file guide][source-2].

- **Control and generation.** **SOURCED** that BIR has no check digit and no character signifying the taxpayer category. The issuing system prevents duplicate assignment with a database check. **UNSOURCED** for any safe synthetic interval or all-generation allocation exclusions. Erroneous or unassigned values of the documented widths pass lexical validation. [Jurisdiction response, §II][source-1].

The tests use the IRD's illustrative short number and synthetic decimal inputs. No taxpayer account was queried. Canonical disclosure preserves the full ten digits. String conversion and JSON return canonical text. Select the masked format for display.

**Native generation.**

Seven-digit BIR payroll route with its significant three-zero left padding. One draw from 1000000 through 9999999, rendered with the IRD’s ten-position left padding. These locally constructed fixtures exercise input handling and formatting. They may coincide with assigned values.

<a id="tt-passport-provenance"></a>

## Trinidad and Tobago ordinary passport number

`tt.passport` · `Stdnum\TT\Passport`

**PARTIAL / FORMAT_ONLY.** The Immigration Division issues ordinary citizen
passports. Its consular guidance distinguishes the old handwritten number from
the machine-readable passport (MRP) number. The accepted lexical forms cover
both. A **LEXICAL_ONLY** Faker constructs the illustrated TA family.
[Government passport service](https://ttconnect.gov.tt/passport/).

- **Handwritten.** **SOURCED** six decimal positions or one letter and six **or seven** decimal positions. Washington's web guidance gives a six-digit example and the T and B single-letter series. Its adult first-issue checklist, under “IDENTIFICATION OF TYPES OF TRINIDAD AND TOBAGO PASSPORT”, additionally specifies “one (1) letter and six (6) or seven (7) digits”. Its fictional T1234567 and B1234567 exemplify the longer branch. The guidance does not establish an allocation table or dates for each series. Old passport numbers retain their historical structure after the books cease to be usable for travel. [Washington embassy, Immigration](https://foreign.gov.tt/missions-consuls/tt-missions-abroad/diplomatic-missions/embassy-washington-dc-us/), [first-issue checklist, p. 1](https://foreign.gov.tt/documents/1808/Checklist_for_1st_Issuance_of_a_MRP-_Adults_16_years_and_over.pdf).

- **Machine-readable.** **SOURCED** two letters followed by six decimal positions. Washington gives TA, TB and TC examples. The Toronto consulate explicitly identifies the “passport number” and also lists BA among examples for renewals. A closed list assembled from either publication can reject another legitimate series. The ministry's rollout brochure describes the 2007 programme and distinguishes the standalone number from its rendering in the two MRZ lines. It supplies no construction for a successor electronic generation. [Washington embassy](https://foreign.gov.tt/missions-consuls/tt-missions-abroad/diplomatic-missions/embassy-washington-dc-us/), [Toronto renewal instructions](https://foreign.gov.tt/documents/252/Document_7_-_MRP_Renewal_Instructions.pdf), [rollout brochure](https://foreign.gov.tt/documents/168/machine-readable-passport-brochure.pdf).

- **Alphabet and spelling.** **CORROBORATED** uppercase ASCII letters and contiguous ASCII decimals. The embassy and consulate use this spelling for the regular application and renewal process. Every position, including a leading zero, is significant. The lexical domain retains unallocated series and all-zero serials because the guidance specifies widths and positions without a minimum. Whitespace, case folding, separators and appended check digits are outside this surface.

- **Allocation and historical coverage.** **UNSOURCED** for mandatory initial letter values beyond individual documented examples, national control rules, all earlier generations and future e-passport numbering. An application reference, birth-certificate PIN, diplomatic class or adjacent MRZ control does not define the standalone citizen passport number.

The Faker uses the TA family independently identified in Washington and Toronto
and draws six decimal positions. Seed 42 yields `TA648615`. Samples can
coincide with allocated values. Neither parsing nor generation proves issuance,
nonassignment, authenticity, identity or travel eligibility. Other real series
could be missed. No holder lookup was performed. String conversion and JSON return canonical text. Select the masked format for display.

<a id="tt-postal-code-provenance"></a>

## Trinidad and Tobago postal code

`tt.postal_code` · `Stdnum\TT\PostalCode`

`tt.postal_code` qualifies the Trinidad and Tobago postal code field. TTPost describes a “Postal Code” comprising three digit pairs for postal district, delivery loop and zone or building. Its brochure shows 12 0110 on both addresses in Figure 4. The UPU specifies “Six digits after the name of the postal district” and prints Chaguanas 500234, Piarco 350462 and a Port-of-Spain box at 150123. TTPost reports that its postcode system covers the entire country. Its separate address standardization project has an administrative-area rollout. [TTPost postcode brochure, Figure 4](https://ttpost.net/wp-content/uploads/2018/04/Postal_Code_Brochure.pdf) · [UPU Trinidad and Tobago, May 2014](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/ttoEn.pdf) · [TTPost national implementation status](https://ttpost.net/news/postal-code/)

**SOURCED.** The field is six ASCII digits. Parse compact text or the single 2+4 space used on the national brochure’s envelopes. Keep compact text for storage and use that grouped presentation when requested. Digit pairs do not identify a verified address, route, institution or rollout date offline.

**Generation.** One draw in 120100–120199 keeps the published Diego Martin district and delivery loop. The synthetic zone or building pair may be assigned.

[source-1]: https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/trinidad-and-tobago-tin.pdf
[source-2]: https://www.ird.gov.tt/PAYE/AnnualReturn/Guide/file/supplemental
