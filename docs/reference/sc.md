# Seychelles

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="sc-tin-provenance"></a>

## Seychelles tax identification number

`sc.tin` · `Stdnum\SC\Tin`

Nine compact decimal digits. The Revenue Commission assigns the TIN independently of the civil NIN.

**PARTIAL.** The Seychelles Revenue Commission (SRC) issues the Tax Identification Number pursuant to Revenue Administration Act 2009, section 35. Its jurisdiction response identifies taxpayers including individual business operators, organisations, partnerships and trusts. It distinguishes the employer's withholding obligations from the employee's identity. The SRC's presumptive-return instructions request both the business's TIN and its owner, senior partner or public officer's national identity number (NIN). Tax is primary, with Company and Person facets. [SRC jurisdiction response, §§I–III, 30 May 2023][source-1] · [SRC, completing the presumptive tax return](https://www.src.gov.sc/wp-content/uploads/2022/12/Completing-the-Presumptive-Tax-Return-Brochure.pdf)

- **Decimal field.** **SOURCED.** The SRC describes the field as “The Tax Identification Number, TIN, is a 9 digit number”. Its return instructions independently specify the nine-digit figure assigned on registration. The parser accepts nine contiguous ASCII digits with significant zeros. Other historical widths and punctuated spellings have not been qualified. [Jurisdiction response, §II][source-1] · [SRC return instructions](https://www.src.gov.sc/wp-content/uploads/2022/12/Completing-the-Presumptive-Tax-Return-Brochure.pdf).

- **Control and allocation.** **SOURCED** for a random assignment algorithm incorporating a checksum. **UNSOURCED** for a universal equation, check position, forbidden remainder or exhaustive allocation table. The SRC jurisdiction response and guidance describe the requirement without the arithmetic. The comparator's fitted weights even disagree with a record in its discovery sample. No inferred rule rejects a prefix, internal position or last digit. Mistyped and unused values therefore pass. [SRC, §II][source-1].

Fixtures are synthetic and exercise all final digits. No holder or taxpayer register lookup was performed. The cited sources establish no reserved synthetic allocation. String conversion and JSON return canonical text. Select the masked format for display.

**Native generation.**

Nine decimal places in the Seychelles Revenue Commission TIN entry field. Draw 0–999999999 and pad to nine places. All positions are library-selected. The Commission describes a random assignment incorporating a checksum, without specifying its position or equation. [Synthetic fixture policy and collision limits](../development/architecture.md#deterministic-generation-and-time)

[source-1]: https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/seychelles-tin.pdf
