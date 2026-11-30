# Madagascar

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="mg-code-postal-provenance"></a>

## Malagasy postal code

`mg.code_postal` · `Stdnum\MG\CodePostal`

`mg.code_postal` identifies Madagascar’s postal-town routing field. The UPU Madagascar “Postcode” sheet states “3 digits to the left of the locality name” and divides it into a province digit and two department (Fivondronana) digits. It illustrates home delivery with 501 Toamasina and a box address with 101 Antananarivo. Paositra Malagasy publishes its own mailing address with BP 555 separately from 101-ANTANANARIVO. [UPU Madagascar, August 2011](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/mdgEn.pdf) · [Paositra Malagasy, head office](https://paositramalagasy.mg/)

**SOURCED.** Three contiguous ASCII digits. The operator’s hyphen joins the code to the locality outside the field. The six province names in the sheet do not by themselves assign numeric values to every possible region or exceptional service. The parser leaves currently unused and special-service values unclassified.

**Generation.** One inclusive draw in 500–599 models the digit prefix of the Toamasina example. It does not check the department or office directory.
