# Haiti

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ht-passport-provenance"></a>

## Haitian ordinary passport number

`ht.passport` · `Stdnum\HT\Passport`

**PARTIAL / FORMAT_ONLY.** Two uppercase ASCII letters and seven ASCII digits
describe the documented ordinary-book family. All seven decimal positions
are significant. The **LEXICAL_ONLY** Faker uses PP and seven decimal draws.

**SOURCED for issuer, field and historical prefix meaning.** The Direction
de l’Immigration et de l’Émigration handles citizen passport applications.
The embassy distinguishes renewal of the passport from issue of an emergency
travel certificate. In August 2009 a Haitian consular officer, after consulting
the Interior Ministry’s passport section, explained that the numeric part was
preprinted before personalisation. The officer identified two initial letters
for the application location, including PP, HA, CU, NY, WA, FL and CH. The
list was expressly incomplete. The parser does not infer a location or restrict
the initial letters to that list. [DIE requirements](https://immigration.mict.gouv.ht/informations-utiles/demande-de-passeport/), [embassy application and renewal](https://www.haiti.org/passport-application/), [Canadian IRB HTI103241.E](https://www.irb-cisr.gc.ca/en/country-information/rir/Pages/index.aspx?doc=452520).

**CORROBORATED for the nine-position envelope** (`ht-passport-letter-decimal-envelope`).
PRADO’s ordinary 2004 and 2009 editions print PP and seven zeros under
“Paspò nimewo / N° Passeport”. Their NIF and type P occupy separate fields.
Both illustrations contain placeholder values. Neither establishes that the
all-zero serial was assigned. Danske Bank independently names “Haiti Passport
Number” and gives `XX9999999`. USCIS Form I-134A asks for the beneficiary’s
most recent passport number and specifies nine positions for Haiti, allowing
one to three letters followed by digits. The intersection of the two receiving
profiles, the issuer’s two-letter series and the two visual fields supports
the exact width here. The MRZ adds its own control. [2004 record](https://www.consilium.europa.eu/prado/en/HTI-AO-02001/index.html), [2004 biodata](https://web.archive.org/web/20190320060802id_/https://www.consilium.europa.eu/prado/images/97359.JPG), [2009 record](https://www.consilium.europa.eu/prado/en/HTI-AO-02002/index.html), [2009 biodata](https://web.archive.org/web/20190320060853id_/https://www.consilium.europa.eu/prado/images/176830.JPG), [bank template, p. 5](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf), [USCIS country-specific field 2.8](https://mobile.reginfo.gov/public/do/DownloadDocument?objectID=137169801).

**CORROBORATED for lexical generation** within the issuer-confirmed PP series.
The independent seven-digit receiving template supplies its decimal positions.
Synthetic negative cases change a required position, width or presentation.

**UNSOURCED for other ordinary series and allocation.** USCIS’s other letter
counts do not identify an ordinary generation. Nor do the sources qualify
a two-letter/six-digit suffix. The decree of 21 January 2021 addresses renewal
of biometric and electronic passports. The DIE’s 2026 Miami announcement
concerns a digital application. Neither establishes an electronic book’s
numbering or a change to an earlier number on renewal. No removable separator,
national control, office codebook or current electronic series is enforced.
An unrelated number can pass and a genuine uncovered family can fail. There
was no holder-level reality test. String conversion and JSON return canonical text. Select the masked format for display. Applications control persistence. Generation carries no assurance of nonassignment, identity or travel
validity. [Decree text, art. 1](https://www.haitilibre.com/article-32883-haiti-flash-publication-d-un-decret-concernant-les-passeports.html), [DIE, 20 January 2026](https://immigration.mict.gouv.ht/die-formulaire-numerique-passeport-consulat-haiti-miami/).

<a id="ht-code-postal-provenance"></a>

## Haitian postal code

`ht.code_postal` · `Stdnum\HT\CodePostal`

`ht.code_postal` identifies the Haitian domestic routing field. The September 2017 UPU Haiti sheet says the country code “forms an integral part of the postcode, even for domestic mail.” It places four digits after HT for department, district, municipality and delivery area, and prints HT6120 for Delmas. The central bank’s Annex 3 “Liste des codes postaux” independently pairs HT6110 with Port-au-Prince and HT6114 with Bois Verna. [UPU Haiti](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/htiEn.pdf) · [Banque de la République d’Haïti, circular 105-1, Annex 3 table 7](https://www.brh.ht/wp-content/uploads/2018/08/circulaire_105-1.pdf)

**SOURCED.** HT immediately followed by four ASCII digits. The library accepts ASCII lowercase letters and restores uppercase in canonical text and on labels. The examples distinguish the literal prefix from country information on a separate address line. District lists give assignments at publication time. They do not justify freezing each digit to the displayed set or promising delivery under current operating conditions.

**Generation.** One inclusive draw in 6100–6199 follows the published Port-au-Prince prefix. The HT prefix and four digits are retained. A generated route can coincide with an assigned one.
