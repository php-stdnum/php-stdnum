# Belize

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="bz-tin-provenance"></a>

## Belize tax identification number

`bz.tin` · `Stdnum\BZ\Tin`

**PARTIAL.** In its jurisdiction submission, Belize states “Belize Tax Service Department issues all Tax Identification Numbers (TIN).” Employees, sole proprietors, partnerships and companies register. A change in business structure can lead to a new TIN. The public identifier has six digits and serves multiple tax types. Tax is primary, with Company and Person facets. [Belize jurisdiction submission, §§I–III](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/belize-tin.pdf) · [BTS Business Tax Guide, p. 10](https://btsbz.azurewebsites.net/wp-content/uploads/2019/10/Business-Tax-Guide_20250929.pdf)

- **Public base.** **SOURCED.** In the 2016 SIGTAS description the TIN “is strictly numeric and consists of six digits”. The official fictional example `000005` demonstrates significant leading zeros. The 2022 submission also describes the six-digit system field. The public parser accepts six contiguous ASCII digits and preserves them all. Unverified separators or local presentations could be rejected. [Belize's archived 2016 submission, §II](https://web.archive.org/web/20160803135541id_/http://www.oecd.org:80/tax/automatic-exchange/crs-implementation-and-assistance/tax-identification-numbers/Belize-TIN.pdf) · [Archived 2022 submission, §II](https://web.archive.org/web/20220308042822id_/https://www.oecd.org/tax/automatic-exchange/crs-implementation-and-assistance/tax-identification-numbers/Belize-TIN.pdf).

- **Historical extensions.** **SOURCED** for SIGTAS. The 2016 §II example shows a single person with the same TIN for personal income tax (suffix 10), business tax (13) and general sales tax (66). These two digits classify the tax obligation. They do not identify a holder category and are excluded from the base contract. Current applicability of those legacy reporting codes is **UNSOURCED**. [2016 jurisdiction submission, §II](https://web.archive.org/web/20160803135541id_/http://www.oecd.org:80/tax/automatic-exchange/crs-implementation-and-assistance/tax-identification-numbers/Belize-TIN.pdf).

- **Internal control and generation.** **SOURCED** for a seventh internal check digit in the Revenue Management System. The current submission states “The check digit is not visible to the taxpayer.” Its equation and a reserved fictional domain are **UNSOURCED**. The public base contains no seventh position against which to check arithmetic. All final digits can pass, including mistyped or unassigned values. [Current submission, §II](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/belize-tin.pdf).

Fixtures cover the issuer's fictional example, the three historical reporting expressions, the hidden seventh digit and synthetic boundaries. String conversion and JSON return canonical text. Select the masked format for display. Debug output redacts the value. Typed framework fields support editing and persistence. No taxpayer account was queried.

The LEXICAL_ONLY Faker selects a decimal value from 0–999999 and pads it to the six SIGTAS positions visible to the taxpayer. The jurisdiction’s fictional illustration confirms significant leading zeros. The hidden seventh check and historical obligation suffixes are outside this public field. No taxpayer record or calculation of the internal check is needed.

<a id="bz-passport-provenance"></a>

## Belizean ordinary machine-readable passport number, P series

`bz.passport` · `Stdnum\BZ\Passport`

**PARTIAL / FORMAT_ONLY.** The supported ordinary machine-readable series consists of uppercase P and seven ASCII digits. Leading zeros are significant. Its **LEXICAL_ONLY** Faker fixes P and draws seven decimal digits. The spelling has no spaces or separators.

**SOURCED for the ordinary document and its personalised number.** The Auditor General examined physical booklets, the Belize Passport Issuance System and the Ordinary Passport Issue Register. Sections 20–20.3 distinguish the “Passport numbers printed inside” from the physical books in which they were misprinted. Section 20.2 records P0000051–P0000075 as an ordinary training batch in February 2005. Section 29.5 records another numbered batch sent to the Belmopan Passport Office. Section 42.3 contrasts an issued ordinary P-series passport in October 2011 with a separate diplomatic passport. The report records a new number on a 2005 replacement. Receipt numbers, nationality certificates and tracking references are separate. This evidence identifies the number printed during personalisation. No equality test against book stock, perforations or application references follows. [Auditor General of Belize, Special Audit – Passport, §§20, 29.5, 39, 42](https://www.audit.gov.bz/wp-content/uploads/2018/07/Passport-Special-Report.pdf).

**CORROBORATED for the historical P family and lexical construction** (`bz-passport-ordinary-series`). Danske Bank's “Belize Passport Number” row specifies `X9999999`. The receiving format independently corroborates seven variable decimal positions in the ordinary P series identified in the issue register. Its letter wildcard provides no independent identification of other ordinary prefixes. Generating a lexical string makes no claim that it was issued, reserved for testing or unassigned. [Receiving formats, Belize row](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED for exhaustive historic or biometric allocations.** The audit dates the introduction of machine-readable passports to February 2005. It records A-series manual jumbo stock, irregular use, and discrepancies between the ordinary and jumbo registers. The ministry publishes separate ordinary application and replacement procedures. The US State Department distinguishes regular, diplomatic and official classes and dates electronic issuance to October 2022. Neither the new generation's suffix nor the proposed two-letter/six-digit alternative was independently established. No handwritten, diplomatic, official or emergency allocation, universal replacement rule, national checksum, MRZ check digit or punctuated spelling is enforced. Genuine documents outside the P family may fail. Unissued strings can pass, and numbers alone cannot identify document class or eligibility. No holder-level lookup was performed. String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence. [Belize Immigration passports](https://immigration.gov.bz/passport/), [application forms](https://immigration.gov.bz/passport/passport-forms/), [US State Department, passports and other travel documents](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Belize.html).
