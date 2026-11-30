# Saint Kitts and Nevis

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="kn-passport-qualification"></a>

## Saint Kitts and Nevis ordinary passport number

**BLOCKED for validation and generation.** Labelled ordinary passport numbers are visible in both a specimen and historical issued documents. The independently documented material does not establish which suffix positions can vary in an identified family.

**SOURCED for the register, classes and specimen.** The Ministry of Foreign Affairs identifies the Immigration Department in Basseterre as issuer of ordinary, official and diplomatic passports. The emergency travel letter is a separate document. The ordinary model KNA-AO-01001 is catalogued from 11 November 2010. Its marked specimen prints uppercase RX and seven decimal positions under “PASSPORT NO.”, separately from type P and country KNA. The MRZ repeats the number before a separate check digit. ID06 reproduces the same specimen. The passport office form distinguishes the passport number and the application number. [Ministry guidance](https://www.mofa.gov.kn/service/passport-and-visa-services/), [PRADO ordinary edition](https://www.consilium.europa.eu/prado/en/KNA-AO-01001/index.html), [PRADO specimen](https://web.archive.org/web/20190320063546id_/https://www.consilium.europa.eu/prado/images/213425.jpg), [ID06, p. 48](https://www.id06.se/wp-content/uploads/2022/06/Referenslista-av-Pass-och-Nationella-ID-som-kan-skannas-for-ID06-2.0-kort-ver.10.2.pdf), [application form](https://sknhcottawa.gov.kn/wp-content/uploads/2018/09/SKN-Passport-Application-Form.pdf).

**CORROBORATED for historical variation only.** Documents reproduced in a witness’s submission to a US House hearing show two personalised type-P books issued in November and December 2011. Both visual fields show R followed by seven decimal characters including the same initial zeros. The separate MRZ includes filler and a check digit. A 2015 book reproduced on p. 17 has a different spelling. The two 2011 books document separate assigned values but come from the same exhibit and period. Neither the publisher nor the witness specifies variable positions. Danske Bank’s illustrative 6–11-character default prints four Zs and seven 9s, without an ordinary-edition link or explanation of which positions may be omitted. It cannot resolve a fixed R or R-plus-zero prefix. [Witness’s submitted exhibits, pp. 16–18](https://oversight.house.gov/wp-content/uploads/2016/02/2016-02-10-Ottolenghi-Testimony-Bio.pdf#page=16), [Danske Bank, p. 9](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED for a reusable series or lexical Faker subset.** The November 2024 passport redesign and April 2026 biometric enrolment programme describe changes to documents and enrolment. Neither defines a new or continuing visual-number allocation. A single RX specimen cannot establish an RX issuance family. No serial range, relationship to blank booklet stock, case conversion, separators or national checksum was qualified. A grammar inferred from these examples could accept unrelated strings and reject other ordinary books. No live holder or passport-record lookup was made and no personal numbers enter the fixtures. [2024 government rollout notice](https://www.sknis.gov.kn/2024/11/04/federation-announces-roll-out-of-new-high-technology-passports-as-part-of-4th-generation-border-management-system-upgrade/), [2026 Citizenship Unit programme](https://ciu.gov.kn/biometrics/).

**Open questions**

**SOURCE_BLOCKED.** The statutory loss declaration labels “Passport Number” separately from date and place of issue. The statute adds no serial positions. The marked RX specimen and two 2011 R books document historical variation. The later redesign does not qualify the suffix grammar. [Passports and Travel Documents Act, loss declaration](https://lawcommission.gov.kn/wp-content/documents/Act17TOC/Ch-06_04-Passports-and-Travel-Documents-Act.pdf)

stdnum-js 1.16.0 accepts the complete cleaned field matching `[A-Z]{1,2}[0-9]{6,7}`. The module cites the US State Department, OFAC, Passport Index and Wikipedia. Synthetic tests cover R and A with six digits and RE with six or seven. Other allowed letter combinations lack ordinary-class evidence. The unchanged specs in 1.16.0 and 1.17.5 contain 5 positive and 4 negative validation cases and one formatting case. No fixture identifies an issued class or generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/kn/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/kn/passport.spec.ts) · [Comparison normalization, checksum and Python coverage](travel-and-post.md#national-passport-numbers)

**Reopen on new evidence only.** A passport-office or document-examiner rule for a dated ordinary R, RX or other printed series. Validation and native generation remain blocked.

<a id="kn-postal-code-provenance"></a>

## Saint Kitts and Nevis postal code

`kn.postal_code` · `Stdnum\KN\PostalCode`

`kn.postal_code` identifies the postal routing field of the named administration. The postal administration’s launch guidance identifies the “St Kitts and Nevis Postal Code Segments” and prints KN0101 for St Kitts and KN0802 for Nevis. The two digit pairs identify the postal zone and delivery district. The operator’s zone list gives actual office and delivery codes, and the December 2017 UPU profile explicitly specifies “KN + 4 digits”. Spaces in the explanatory diagram separate components for teaching. The mailing examples print a contiguous field. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/knaEn.pdf) · [Government Information Service, launch guidance](https://www.sknis.gov.kn/2016/09/05/st-kitts-nevis-postal-code-system-skn-pcs/) · [St Kitts Postal Services, zone and district list](https://post.kn/wp-content/uploads/2021/08/St-Kitts-Nevis-Postal-Zones-Delivery-Districts.pdf)

**SOURCED.** KN immediately followed by four ASCII digits. Canonical prefix is uppercase. The federation uses a single postcode system. Zone/district assignment is unchecked on both islands. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 1 through 99 using the template `KN01%02d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
