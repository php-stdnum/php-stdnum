# Congo, The Democratic Republic of the

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="cd-code-postal-provenance"></a>

## Postal code of the Democratic Republic of the Congo

`cd.code_postal` · `Stdnum\CD\CodePostal`

`cd.code_postal` identifies the SCPT national routing field. The Congolese postal nomenclature describes the “code postal de la RDC” as a “suite de sept (7) chiffres”. The September 2022 UPU sheet prints “7 digits to the left of the locality name” and identifies the components as province, city or township, sector or neighbourhood, and delivery area or postal office. It shows 1003071 in Kinshasa and 3202011 in Kwilu. SCPT officials subsequently described their public address directory to the Agence Congolaise de Presse. This supports actual assignments without requiring the directory to be online during validation. [SCPT national nomenclature](https://www.awa-afrika.com/veillejuridique/NomenclatureDuCodePostalDeLaRDC.pdf) · [UPU, Democratic Republic of the Congo](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/codEn.pdf) · [ACP, operator interview, October 2024](https://acp.cd/economie/pt-numerique-un-annuaire-de-codes-postaux-pour-ameliorer-la-qualite-des-services/)

**SOURCED.** Seven contiguous ASCII digits, grouped conceptually 2+2+2+1. Printing and storage preserve all positions without internal separators. Urban, rural, box and poste restante address examples use the same field. The older nomenclature also lists 7101011 for Kambove and 7101020 for Basanga. The lexical parser accepts combinations absent from dated administrative tables and does not infer office presence or delivery coverage from the suffix. The separate CG postal administration has no bearing on this selector.

**Generation.** Use prefix 1003, one inclusive 01–99 two-digit neighbourhood draw and the office-series ending 1. This is a lexical subset of the Kinshasa example, independent of any directory. Assignment and deliverability are unchecked.
