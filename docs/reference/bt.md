# Bhutan

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="bt-postal-code-provenance"></a>

## Bhutanese postal code

`bt.postal_code` · `Stdnum\BT\PostalCode`

`bt.postal_code` identifies Bhutan’s domestic routing field. Under “Postcode type and position” the UPU Bhutan sheet specifies “5 digits characters to the right of the locality name.” Its glossary assigns first-position codes 1 western, 2 southern, 3 central and 4 eastern. The other positions describe district, subdistrict and delivery area. Bhutan Post maps offices in all four ranges, including Thimphu 11001, Samtse 22001, Bumthang 32001 and Trashigang 42001. [UPU Bhutan, February 2010, coding diagram and glossary](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/btnEn.pdf) · [Bhutan Postal Corporation, board report, office map on printed p. 4](https://bhutanpost.bt/forms/bdr2024.pdf)

**SOURCED.** Five contiguous ASCII digits, starting with 1–4. The four-region assignment supplies region corroboration. No district, subdistrict or delivery-area allocation table is imposed. The military illustration joins the locality to the postcode with a hyphen outside the numeric field. The same sheet’s contact block has an isolated four-digit 1101, inconsistent with the stated width, repeated address specimens and subsequent Bhutan Post office map. It does not qualify a second width.

**Generation.** One inclusive draw in 11000–11099 retains the first three digits of the Thimphu specimen. The recipient’s office and address remain unchecked.
