# Cameroon

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="cm-passport-qualification"></a>

## Cameroonian ordinary passport number

**BLOCKED.** The 2013 and 2021 ordinary models have a distinct passport-number field. Neither the relevant decrees nor the examined biodata illustrations establish a complete national serial grammar.

- **Earlier passports.** **SOURCED for the historical limitation.** The Canadian IRB's May 2005 investigation identified the ordinary issuing authority but could not establish the meaning of the numbers on the photograph page. The 2017 amendment concerns Decree 2013/002 of 4 January 2013. Neither source supplies a transferable numeric series. [IRB CMR43569.FE, p. 3](https://www.justice.gov/sites/default/files/eoir/legacy/2014/01/16/CMR43569.FE.pdf), [Decree 2017/308](https://spm.gov.cm/site/sites/default/files/decret%202017_308.pdf).

- **CMR-AO-02001, first issued 1 October 2013.** **SOURCED for field identity.** The ordinary CEMAC biodata page shows type PO, country CMR and “N° de Passeport / Passport No.”. Only the two initial round characters are unobscured. The MRZ has two padding positions before its control in this example. The inner-page numbering image also conceals much of the serial. Neither image establishes the obscured alphabet or allocation. [PRADO 2013](https://www.consilium.europa.eu/prado/en/CMR-AO-02001/index.html), [redacted biodata page](https://wayback.archive-it.org/all/20190330045636/https://www.consilium.europa.eu/prado/images/296556.jpg), [inner-page numbering](https://wayback.archive-it.org/all/20190330045642/https://www.consilium.europa.eu/prado/images/296574.jpg).

- **CMR-AO-03001, first issued 8 July 2021.** **SOURCED for authority, classes and number identity.** Decree 2021/347 distinguishes the ordinary green book in art. 3 and gives issuing responsibility to the Delegate General for National Security in art. 10. Article 4(7) lists “passport number” separately from type and country code. Article 4(9) specifies the laser-perforated passport number on visa pages. Article 27 repeals the earlier design rules and preserves already-issued books until expiry. The DGSN's 2025 specimen leaflet depicts three differently coloured covers and asks for the passport number on a loss declaration. No serial allocation or alphabet appears there. [Presidential decree](https://prc.cm/files/59/50/e4/31a9d5aef1bd5a31adf64dacac6f13b8.pdf), [PRADO 2021](https://www.consilium.europa.eu/prado/en/CMR-AO-03001/index.html), [DGSN specimens and renewal](https://www.dgsn.cm/wp-content/uploads/2025/05/Depliant-Passport-2025.pdf).

**UNSOURCED** for total width across issues, mandatory prefix, letter/digit positions, separators, check digit and a constructive subset. The ICAO field capacity would admit unrelated strings and cannot recover the obscured national serial. Restricting numbers to the start of one 2013 example could exclude other ordinary issues. No private issuance check or Faker domain was available. Reopen with a national formation specification or independently corroborated, readable ordinary series for either design.

**Open questions**

**SOURCE_BLOCKED.** The DGSN’s 2025 ordinary-book notice asks for the previous passport or a loss/theft declaration giving its number and separates ordinary, service and diplomatic books. It gives no composition for the personalised field. The 2013 MRZ contains padding, which itself defeats use of its capacity as the printed width. [DGSN passport guide](https://www.dgsn.cm/wp-content/uploads/2025/05/Depliant-Passport-2025.pdf)

stdnum-js 1.16.0 accepts the complete cleaned field matching `[A-Z0-9]{9}`. The module cites a Canadian refugee-board response via Refworld, commercial processing sources and Wikipedia and tests nine decimal digits and two letters/seven digits within an unrestricted nine-character mask. The unchanged specs in 1.16.0 and 1.17.5 contain 2 positive and 3 negative validation cases and one formatting case. No fixture identifies an issued class or generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/cm/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/cm/passport.spec.ts) · [Comparison normalization, checksum and Python coverage](travel-and-post.md#national-passport-numbers)

**Reopen on new evidence only.** An assigned visual-number specification for the 2013 or 2021 ordinary series. Validation and native generation remain blocked.
