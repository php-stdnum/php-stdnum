# Guinea

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Guinean ordinary passport number](#gn-passport-qualification)
- [Guinean permanent fiscal identification number](#gn-nifp-provenance)
- [Guinean routing radical](#gn-postcode-source-blocker)

<a id="gn-passport-qualification"></a>

## Guinean ordinary passport number

**BLOCKED for validation and generation, 25 November 2026.** The ordinary
passport field is identifiable. The examined 2014 and 2018 examples repeat
the same specimen number. Neither edition supplies an independently qualified
rule for the changing characters in an assigned number.

**SOURCED for issuing authority and identity.** The Ministry of Security and
Civil Protection describes the green ordinary passport. The national services
portal identifies the ministry as issuing authority, with Louba Services and
IRIS as technical operators. Articles 30–32 of Law L/2023/0019/CNT of
25 October 2023 define the secure biometric passport, distinguish ordinary,
diplomatic and service classes, and list “le Numéro personnel d’identification
du titulaire” and “le Numéro du Passeport” as separate fields.
[Ministry guidance](https://mspc.gov.gn/services-aux-usagers/),
[government issuance service](https://service-public.gov.gn/ova_sev/demande-et-renouvellement-de-passeport/),
[law, arts. 30–32 (reproduction)](https://www.guinee360.com/wp-content/uploads/2025/05/Loi-No-0019-sur-lidentification-des-personnes-physique-Guinee.pdf).

**GIN-AO-02001, first issued 14 May 2014**

The biodata page marked Specimen labels the type PO, country GIN and passport number O followed by eight zeros. The fifteen-position personal number is separately labelled. The separate MRZ control 8 disambiguates the initial O from a zero for this example. [Model](https://www.consilium.europa.eu/prado/en/GIN-AO-02001/index.html), [biodata image 271657](https://web.archive.org/web/20190330051551id_/https://www.consilium.europa.eu/prado/images/271657.jpg).

**GIN-AO-03001, first issued 1 August 2018**

PRADO's substrate image reproduces the whole identity page. The printed passport number, personal number and fictitious identity repeat the 2014 specimen. The issue date and security design change. The perforated inner-page numbering is a distinct physical observation. [Model](https://www.consilium.europa.eu/prado/en/GIN-AO-03001/index.html), [biodata image 307341](https://web.archive.org/web/20190330051603id_/https://www.consilium.europa.eu/prado/images/307341.jpg).

**UNSOURCED for rejection or construction.** These examples identify
individual labels, significant printed zeros and a nine-character specimen.
They do not establish an ordinary O-only, arbitrary-letter or initial-digit
series, eight variable decimal positions, separators, a national checksum, or
the extent of pre-biometric and later issues. The Canadian Immigration and
Refugee Board explicitly draws its ordinary-book description from PRADO.
Danske Bank labels a fifteen-position date-bearing mask as the Guinea passport
number. On both ordinary books that description corresponds to the personal
field. Either proposed length could reject issued passports, and a general
nine-character rule would admit unrelated strings. No personal-register
existence check or constructive domain was available. Reopen when a competent
source specifies the visual number of an ordinary generation.
[IRB, September 2017](https://www.irb-cisr.gc.ca/en/country-information/rir/Pages/index.aspx?doc=457273&pls=1),
[Danske Bank, p. 5](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**Open questions**

**SOURCE_BLOCKED.** A French administrative judgment quotes Guinea’s May 2014 ministry note defining the 15-position *national identification number*. This confirms why the banking form cannot establish the passport field. The 2014 and 2018 ordinary specimens still repeat the same O/zero value. [Nantes administrative court, §7](https://www.legifrance.gouv.fr/juri/id/CETATEXT000044254743) · [2014 ordinary model](https://www.consilium.europa.eu/prado/fr/GIN-AO-02001/index.html)

stdnum-js 1.16.0 accepts the complete cleaned field matching `[A-Z0-9][0-9]{8}`. The module cites both PRADO designs, PAF, OFAC and Wikipedia. It tests D/eight digits and the O/zeros example. Its admission of a numeric initial and any decimal tail exceeds that specimen. The unchanged specs in 1.16.0 and 1.17.5 contain 2 positive and 4 negative validation cases and one formatting case. No fixture identifies an issued class or generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/gn/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/gn/passport.spec.ts) · [Comparison normalization, checksum and Python coverage](travel-and-post.md#national-passport-numbers)

**Reopen on new evidence only.** A personalised ordinary-series instruction, or independent document examination establishing the visual number’s variable positions. Validation and native generation remain blocked.

<a id="gn-nifp-provenance"></a>

## Guinean permanent fiscal identification number

`gn.nifp` · `Stdnum\GN\Nifp`

**PARTIAL · control-constrained Faker.** The Direction Nationale des Impôts (DNI, now DGI) specifies the *Numéro d’identification fiscale permanent*. Its 2019 reform presentation records assignments from January 2019. The order of 24 July 2019 instituted the NIFp for the persons and entities in article 2. Articles 3–5 distinguish conversion of the earlier identifier and assignment on registration. Article 6 separately identifies a temporary CPU for occasional transactions. Registration through APIP and the trade register are separate from the tax authority's assignment and activation. A local number establishes neither tax standing nor authority to transact. [DNI reform presentation, sections III–IV](https://www.impots.cm/sites/default/files/documents/reformes_de_la_direction_nationale_des_impots_de_guinee.pdf), [Budget Ministry implementation plan, July 2019](https://mbudget.gov.gn/wp-content/uploads/2019/09/PLAN-D%E2%80%99ACTION-PRIORITAIRE-SUR-LE-PROJET-NIFp-ET-ASSAINISSEMENT-DES-REPERTOIRES-JUILLET-2019.pdf), [order A/2019/4860, reproduced text](https://www.legisguinee.com/textes/arrete-2019-4860-instauration-modalites-attribution-numero-identification-fiscal)

- **Width and display.** **SOURCED.** The 30 November 2018 specification, C.1 §8 (PDF p. 3), says “Le NIFp se présente sous la forme d'une séquence de 8 chiffres complétée par un chiffre calculé”. The diagram shows three hyphen-separated triples. Accept nine compact ASCII digits or those exact triples, and retain all nine digits. A separate establishment identity extends the NIFp with establishment and control fields. Its additional digits belong to that registration. [DNI functional specification][source-1].

- **Terminal control.** **SOURCED.** Section C.1 §8 explicitly names Luhn for this NIFp, using a zero placeholder to calculate the ninth digit. On the complete number, double positions 2, 4, 6 and 8 from the left, sum the decimal digits of the products and remaining positions, and require divisibility by ten. Eleven fully printed nine-digit NIFp entries in the DGI guide's p. 6 screenshot independently satisfy this equation. The same table includes truncated CNT workflow labels for pending cases. Those labels provide no permanent-number grammar. [DNI specification, C.1 §8][source-1], [DGI taxpayer guide, 15 March 2021, pp. 6–7](https://dgi.gov.gn/wp-content/uploads/2022/09/N%C2%B06-guide-utilisateur-contribuable.pdf).

- **Body and assignment.** **SOURCED** for pseudo-random body assignment. **UNSOURCED** for exhaustive allocation and reserved ranges across implementations. A checksum-valid zero-prefixed string, unused body or obsolete registration can pass. Earlier tax references, incomplete registrations and other typography may require identification by the tax authority. Personal-record existence has no offline test. [DNI specification, C.1 §8][source-1], [DNI reform presentation](https://www.impots.cm/sites/default/files/documents/reformes_de_la_direction_nationale_des_impots_de_guinee.pdf).

The structural Faker selects an eight-significant-digit body (10,000,000 through 99,999,999) in one portable draw, appends the standard control and ignores the clock. The qualified domain follows the issuer's eight-digit integer construction. Reproducing the issuing software's allocation sequence, avoiding collisions and proving nonassignment are outside that guarantee. Independent synthetic vectors exercise zero and nonzero residues, all single-digit control alternatives, grouping and seed anchors. String conversion and JSON return canonical text. Select the masked format for display.

<a id="gn-postcode-source-blocker"></a>

## Guinean routing radical

**SOURCE_BLOCKED for a current selector and native Faker.** The March 2005 UPU sheet identifies the routing radical as the postcode and states that the “radical code (postcode) is composed of three digits”. A region digit 0–4, municipality and office identify the destination. Its examples include 001 for Conakry, 100 for Kindia and 200 for Labé. It puts the addressee’s P.O. box in a separate delivery suffix, as in 001 BP 457. The sheet establishes an independently identifiable historical routing field. [UPU Guinea, March 2005](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/ginEn.pdf)

**Later evidence.** The UPU format table gives `999 N`. Its 2026.1 database lists Guinea at level A (postcodes for localities and streets), last updated in 2020.1. The US State Department labels 001 as the postal code of its Conakry education centre’s walk-in address and gives Washington, DC for mail. These sources corroborate the field and continued use of 001 in an address. Neither shows which radicals the operator currently uses for domestic routing. [UPU format table, printed p. 10](https://www.upu.int/getmedia/d3a74ae8-f1f2-4c1a-ac1d-e2ef7e992159/General-Addressing-Issues) · [UPU 2026.1 dataset coverage and dates](https://www.upu.int/getmedia/65700349-c819-4401-a04b-a3bad4b221bb/updatedDocumentsPostCodeEn) · [EducationUSA Conakry](https://educationusa.state.gov/educationusa.state.gov/centers/educationusa-conakry.html)

The ministry described a new national addressing project in August 2024. In April 2025, a WARDIP mission with La Poste Guinéenne and the national postal administration still recommended deploying a postal coding system. Its report provides no transition date or mapping to the 2005 radicals. Reopen when a dated operator routing instruction identifies the applicable radicals or independently documented domestic dispatches establish the period and office assignments. Pending that evidence, close routine research and defer generation. [Ministry bulletin, August 2024](https://mpten.gov.gn/file/2024/09/Bulletin-Aout-6-1.pdf) · [WARDIP mission, 20–26 April 2025](https://www.wardip-guinee.org.gn/mission-d-echanges-sur-le-secteur-postal-en-tunisie-dans-le-cadre-du-programme-wardip-du-20-au-26-avril-2025)

[source-1]: https://dgi.gov.gn/wp-content/uploads/2022/09/N%C2%B0-12-Cahier-de-Charges-NIF-p.pdf
