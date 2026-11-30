# Tuvalu

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="tv-postcode-provenance"></a>

## Tuvaluan postcode

`tv.postcode` · `Stdnum\TV\Postcode`

`tv.postcode` identifies the Tuvalu Postal Division's locality routing field. The August 2023 UPU sheet names it “Postcode”. Its diagram labels the two parts “country ISO code” and “locality”. A heading calls the field “6 digits”, but the diagram and every printed mailing specimen use three letters and three digits. The Postal Division itself gives TUV150, also used in the box example on a separate line from the box number. Other delivery examples give TUV120 and TUV710. The UPU's 2026.1 product documentation, file 2, lists Tuvalu as level B (postcodes for localities), version 2023.3, with 55 locality records. File 5, p. 62, explains the island information held alongside the locality. [UPU, Tuvalu](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/tuvEn.pdf) · [UPU database documentation, edition 2026.1](https://www.upu.int/getmedia/65700349-c819-4401-a04b-a3bad4b221bb/updatedDocumentsPostCodeEn)

**SOURCED.** Require the prefix TUV and exactly three contiguous ASCII digits. Fold ASCII letter case on input and print the uppercase prefix directly before the digits, as in the official envelopes. Preserve leading locality zeros. The diagram's visual separation of components supplies no mailing separator. The UPU lists Tuvalu among destinations where international mail does not require a postcode. The parser accepts unassigned localities and checks no administrative or island allocation. Syntax alone supplies no detection corroboration. [UPU international mailing requirements](https://www.upu.int/getmedia/d3a74ae8-f1f2-4c1a-ac1d-e2ef7e992159/General-Addressing-Issues) · [Official presentations](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/tuvEn.pdf)

**Generation.** One inclusive draw from 100 through 199 follows the observed TUV1xx subset. Prefix the result with TUV. The clock has no effect. Synthetic outputs may coincide with assigned codes. No address, delivery or island membership follows from the generated string.
