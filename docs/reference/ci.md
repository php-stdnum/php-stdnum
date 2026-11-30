# Côte d'Ivoire

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ci-passport-provenance"></a>

## Ivorian ordinary passport number

`ci.passport` · `Stdnum\CI\Passport`

**PARTIAL / FORMAT_ONLY.** The 2008 biometric ordinary-book profile has two
ASCII digits, two uppercase ASCII letters and five ASCII digits. Every
position, including the first zero in a numeric run, is significant. The
**LEXICAL_ONLY** Faker fixes the illustrated 58CI and draws five digits.

**SOURCED for authority and field identity.** Order 165 MI/MEF of 15 May
2008 governs the “passeport national ordinaire”. The Sous-direction de la
Police de l’Air et des Frontières verifies applications (art. 5). The biometric
book was launched on 29 July 2008. PRADO gives first issue as 31 July 2008.
The form distinguishes “N° du passeport précédent” from the CNI or identity
attestation. Article 3’s payment transaction number and the lost-passport
number in art. 7 serve different purposes. The ECOWAS model distinguishes
repeating the booklet serial by perforation from an additional registration
number. It supplies no Ivorian positional rule. [Ministerial order](https://www.gouv.ci/doc/ArreteMinisterielNouveauPasseport.pdf), [government launch notice](https://www.gouv.ci/actualite/passeport-biometrique-fologo-lance-loperation-2620), [ordinary passport application](https://liberia.diplomatie.gouv.ci/fichiers/1467216783formulaire-passeport-ci.pdf), [ECOWAS Decision A/DEC.1/5/2000, annex](https://bureaucedeao.sn/wp-content/uploads/2020/07/Passeport-cedeao-Decision-A-DEC-1-5-2000-du-1er-mai-2000.pdf).

**CORROBORATED for the nine-position envelope**
(`ci-passport-digit-letter-decimal-envelope`). PRADO’s type-P specimen,
issued by S/D PAF, labels both the visual passport number and the CIV
country code. Under “Passeport N° / Passport N°” the nine-position value
starts with 58CI followed by five digits, the first of them zero. The MRZ
repeats the number with a separate check digit. Danske Bank specifies
“Ivory Coast Passport Number” and the independent template `99XX99999`.
The demonstrated visual positions and the bank’s field agree. Neither
source defines a date, agency or class encoded in the first four positions.
The **CORROBORATED** constructive subset fixes those four positions to the
printed example and uses the bank’s five numeric positions. Only synthetic
values and spelling mutations enter the fixtures. [PRADO CIV-AO-02001](https://www.consilium.europa.eu/prado/en/CIV-AO-02001/index.html), [ordinary biometric biodata](https://wayback.archive-it.org/all/20190330045620/https://www.consilium.europa.eu/prado/images/89114.JPG), [bank template, p. 5](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED for earlier and subsequent allocations.** The 1995 ordinary
model has a distinct personal-number field. Its redacted printed passport
number exposes only two digits and LB, with insufficient evidence for a
complete suffix. SNEDAI’s renewal guidance concerns enrolment for the
biometric book and supplies no later issue-series specification. The
JavaScript comparator's conjecture supplies no national rule. Any other
ordinary, service or diplomatic edition, national control, allocation
range or removable separator lacks qualification here. The envelope can
admit unissued or unrelated values and reject genuine uncovered issues.
No holder-level reality check was available. String conversion and JSON return canonical text. Select the masked format for display. Validation and generation do
not establish identity, uniqueness, nonassignment or permission to travel.
[PRADO CIV-AO-01001](https://www.consilium.europa.eu/prado/en/CIV-AO-01001/index.html), [earlier biodata](https://web.archive.org/web/20190320044005id_/https://www.consilium.europa.eu/prado/images/77120.JPG), [SNEDAI biometric renewal FAQ](https://snedai.com/faq-passeport-biometrique/).
