# Grenada

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="gd-tin-provenance"></a>

## Grenada tax identification number, six-digit profile

`gd.tin` · `Stdnum\GD\Tin`

Six contiguous decimal digits in the documented taxpayer identification profile.

**Generation.** Generate the six pre-G-TAX remittance positions with leading zeros. The successor identifiers and longer VAT registrations have separate scope.

**PARTIAL.** The Inland Revenue Division (IRD) assigns a Tax Identification Number (TIN) to registered taxpayers. The jurisdiction response covers entities and individuals with a filing or direct-tax liability. This contract covers the six-digit base TIN documented for tax remittance forms and statements before the G-TAX migration. Tax is primary, with Company and Person facets. [Grenada jurisdiction submission, §§I–III](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/grenada-tin.pdf) · [IRD G-TAX FAQs 8 and 21, August 2024](https://web.archive.org/web/20240807173100id_/https://ird.gd/gtax/index.html)

- **Legacy base.** **SOURCED.** Grenada describes “a six (6) digit unique number” as its complete structure. The canonical string retains each of the six ASCII digits. No published control, separator, prefix table or lower allocation bound limits this base in §II. Applied arithmetic or stripping zeros could reject documented shapes. Any mistyped or unassigned six-digit value can pass. [Jurisdiction submission, §§II–III](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/grenada-tin.pdf).

- **Government migration.** **SOURCED.** On 26 January 2024 the Ministry of Finance announced new TINs for existing taxpayers in the first VAT, PAYE and corporate-income-tax instalment cohorts. IRD's 2024 FAQ 8 says existing IDs are stored for 2023 and earlier tax history and announces replacement for all taxpayers by year end. The rollout announcement, FAQ and subsequent official onboarding brochure supply no lexical rule for the newly assigned number. A universal contemporary width, prefix or arithmetic remains **UNSOURCED**. Current G-TAX TINs can fall outside this profile. [Ministry launch notice, p. 2](https://www.finance.gd/docs/2024/Press%20Release%20-%20Inland%20Revenue%20Division%20%28IRD%29%20Launches%20a%20New%20Digital%20Tax%20Administration%20System-%20GTAX.pdf) · [IRD FAQ 8](https://web.archive.org/web/20240807173100id_/https://ird.gd/gtax/index.html) · [Government onboarding brochure](https://www.gov.gd/documents/getting-started-with-gtax/download).

- **VAT scope.** **SOURCED.** VAT Act §114(1) allows a VAT-specific identification number which “may be the same as or related to” another tax identifier. IRD's VAT guidance describes additional digits for VAT purposes. The base TIN has no mandatory VAT suffix. An extended filing identifier requires separate context. [VAT Act §114](https://grenadaparliament.gd/wp-content/uploads/2021/08/Cap333A-VALUE-ADDED-TAX-ACT.pdf) · [IRD VAT guidance](https://web.archive.org/web/20260606100448id_/https://www.ird.gd/taxes/value-added-tax).

- **Allocation and generation.** **UNSOURCED** for a safely reserved generation interval. Synthetic tests cover significant zeros, every terminal digit, width boundaries and VAT-like extensions. No taxpayer record or G-TAX lookup was used. Actual assignment and undocumented legacy presentations remain untested.

The identifier can belong to a person. Default formatting, string conversion and JSON return canonical text. Select the masked format for display. Debug output redacts the identifier. Typed framework fields support editing and persistence.

**Native generation.** Generate the six pre-G-TAX remittance positions with leading zeros. The successor identifiers and longer VAT registrations have separate scope. 1 decimal draw, 0–999999, padded to six digits. The injected clock is ignored. Local fixtures can coincide with an issued value.

<a id="gd-passport-provenance"></a>

## Grenadian ordinary passport number, historical G series

`gd.passport` · `Stdnum\GD\Passport`

**PARTIAL / FORMAT_ONLY.** The ordinary model catalogued from March 2001 supports a printed G followed by seven ASCII decimal digits. The **LEXICAL_ONLY** Faker fixes the witnessed uppercase G and generates seven digits, preserving leading zeros.

**SOURCED for issuer, register and class.** The Immigration and Passport Department issues the national passport. PRADO GRD-AO-01001 identifies the blue ordinary “PASSPORT” first issued on 1 March 2001. Its data page labels the passport number separately from type P, issuing country GRD and issuing office. Under the Passports Regulations 2018, ordinary applications and renewals use Schedule I, with a receipt for the fee. Regulation 11 preserves the remaining validity of existing CARICOM passports, subject to cancellation or withdrawal. The embassy describes later machine-readable electronic books. The rollout and subsequent changes in validity give no assignment dates for G. [PRADO, GRD-AO-01001](https://www.consilium.europa.eu/prado/en/GRD-AO-01001/index.html), [2018 regulations, regs. 3–4 and savings provision](https://grenadaparliament.gd/wp-content/uploads/2021/08/S.R.O.-15-of-2018-Passports-Regulations.pdf), [Grenadian embassy, consular services](https://gndembassyprc.mofa.gov.gd/consular-services/consular-services-for-citizens-of-grenada/).

**CORROBORATED for the bounded G family and its constructive lexical subset** (`gd-passport-ordinary-series`). The PRADO data page prints G and seven decimal characters, including leading zeros, under “Passport No./N° de passeport”. The MRZ repeats the eight visual characters before a filler and separate verifier. Danske Bank’s independent “Grenada Passport Number” row gives the eight-position mask `X9999999`. The receiving instruction supports seven variable digit positions. The contract fixes the prefix demonstrated on the ordinary document and accepts the contiguous uppercase spelling. Tests and Fakers use synthetic values. [PRADO biodata image](https://web.archive.org/web/20190320055442id_/https://www.consilium.europa.eu/prado/images/91018.JPG), [Danske Bank identifier formats, p. 4](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED** for the allocation limits, the serial of the later CARICOM or electronic books, other letter prefixes, a six-digit suffix, diplomatic or official series, equivalence to booklet production or perforation numbers, alternative separators or a national checksum. A matching string may belong to another identifier or to an unassigned value. An ordinary book of another series may fail. No holder-level reality test was performed. String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence.
