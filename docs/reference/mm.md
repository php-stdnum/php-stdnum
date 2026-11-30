# Myanmar

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="mm-postcode-provenance"></a>

## Myanmar quarter or village tract postcode

`mm.postcode` · `Stdnum\MM\Postcode`

**Accepted bounded profile.** `mm.postcode` covers the quarter or village tract routing field. The UPU identifies the “Postcode” as “7 digits (for Quarter and Village Tract)” and divides it into two state/region positions, two town/township positions and three quarter/village tract positions. The Myanmar Post publication identifies “7 Digit For Quarter & Village Tract” and maps 08 + 68 + 002 to Ta Pin Shwe Htee Quarter. Other UPU examples include 0505001 at Pyigyitagon and 1118001 at Yangon General Post Office. Seven contiguous ASCII digits, including significant initial zeros, are **SOURCED**. The nearby comma and the coding diagram’s spaces are outside the field. [UPU Myanmar, November 2022](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/mmrEn.pdf) · [Myanmar Post, September 2021 seven-position release](https://raw.githubusercontent.com/MyanmarPost/MyanmarPostalCode/main/README.md)

The operator’s current lookup also returns branch records. Kannyuntkwin has six-digit postcode 087301 and five-digit old_postcode 08145. Mayangone International EMS has 111102 and 11112 in those fields. These branch identifiers have different granularity from the quarter/tract code. Their grammar and period of use belong to a separate review. The selector makes no claim about universal rollout, branch conversion or service at an address. [Myanmar Post postcode and office finder](https://myanmarpost.com.mm/postcode)

**Generation.** One uniform draw from 505001–505999 renders seven digits with zero padding. This constructs quarter/tract-shaped values under Pyigyitagon’s documented 0505 prefix. Assignment of an individual three-digit suffix remains unchecked.
