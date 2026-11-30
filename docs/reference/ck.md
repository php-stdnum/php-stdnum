# Cook Islands

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ck-rmd-provenance"></a>

## Cook Islands Revenue Management Division number

`ck.rmd` · `Stdnum\CK\Rmd`

Five contiguous ASCII decimal digits in the RMD taxpayer field.

**Generation.** Generate all five ASCII positions of the Collector’s RMD return field, retaining leading zeros. The 100,000 possible spellings can readily collide with registered taxpayers. Allocation and any issuer control remain open.

**PARTIAL.** The Ministry of Finance and Economic Management (MFEM) describes RM1 as the form to “apply for an individual RMD number”. RM2 covers business registrations. The Cook Islands’ OECD submission identifies the same Revenue Management Division number for individuals and entities, issued on application or referral. One selector, `ck.rmd`, has Tax, Company and Person facets. Incorporation, VAT/PAYE obligations and an eTax login are separate from the taxpayer identifier. [MFEM registration](https://www.mfem.gov.ck/registration) · [Jurisdiction submission, §§I–III][source-1]

- **Width and alphabet.** **SOURCED.** Section II specifies “Numeric and must be 5 digits, e.g. NNNNN”. Accept five ASCII decimal characters, preserving every zero. MFEM’s 2024 individual filing notice independently gives the same width. Padding a short value or stripping punctuation would change what the user supplied. [Jurisdiction submission, §II][source-1] · [MFEM filing notice](https://www.mfem.gov.ck/post/notice-to-all-pa-enua-individual-taxpayers).

- **Historical use and authority.** **SOURCED for the field.** Item 2 of the RM5 annual return for 2003–2011 asks for the RMD number. The Income Tax Amendment Act 2013 §33 replaced §218 from 1 January 2014. It requires each taxpayer to have an “identification number, known as an RMD number, as allocated by the Collector.” Neither the historical form nor the amendment specifies a historical width or digit function. [MFEM historical RM5](https://www.mfem.gov.ck/_files/ugd/dbdf40_bd53682d45a9404ba8c0054b4494c883.pdf) · [Amendment §§2, 33](https://parliament.gov.ck/wp-content/uploads/2022/06/Income-Tax-Amdt-No.-18.pdf).

- **Prefix, control and allocation.** **UNSOURCED** (`ck-rmd-allocation`). The jurisdiction response expressly asks about check digits but gives only the five-digit shape. MFEM’s payment instructions distinguish the RMD, tax type and filing period. Its worked reference `12345VAT0123` illustrates one RMD component. These sources supply neither weights, remainder rules, reserved prefixes nor a test series. A mistyped or unallocated five-digit value can pass, and an undocumented historical spelling could be rejected. [MFEM payment reference](https://www.mfem.gov.ck/payments) · [Jurisdiction submission, §II][source-1].

JavaScript 1.16.0 cleans separators and checks five digits. Its tests cover leading zeros, width and alphabet. It cites the same jurisdiction submission. Python 2.2 has no Cook Islands RMD implementation. Reopen a rejecting control on a dated Collector instruction for this field specifying the positions, arithmetic, exceptions and applicable allocations, with an independent issuer example that discriminates the rule. Any newly excluded inputs require compatibility review. [Pinned JavaScript implementation and tests](https://github.com/koblas/stdnum-js/tree/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/ck)

The five-position field has only 100,000 possible strings and the number can identify a person. The public fixtures are synthetic constructions from the published mask. No holder-level issuance comparison was performed. String conversion and JSON return canonical text. Select the masked format for display. Explicit canonical access returns the five submitted digits.

**Native generation.** Generate all five ASCII positions of the Collector’s RMD return field, retaining leading zeros. The 100,000 possible spellings can readily collide with registered taxpayers. Allocation and any issuer control remain open. 1 decimal draw, 0–99999, padded to five digits. The injected clock is ignored. Local fixtures can coincide with an issued value.

[source-1]: https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/cook-islands-tin.pdf
