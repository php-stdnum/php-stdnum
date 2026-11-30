# Namibia

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="na-postcode-provenance"></a>

## Namibian postcode

`na.postcode` · `Stdnum\NA\Postcode`

`na.postcode` identifies the national postal-routing field. NamPost defines Phase 1 as a “five-numeric character design” for delivery through its postal infrastructure and states “The third character in this Phase 1 design is always zero.” Its updated published postcodes include Windhoek 10005, Swakopmund 13001 and Keetmanshoop 23001. The UPU separately identifies the rural six-digit delivery-point identifier. [UPU Namibia](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/namEn.pdf) · [NamPost, structure and update](https://www.nampost.com.na/postal/postal-codes) · [NamPost, updated national postcodes](https://www.nampost.com.na/uploads/documents/cd93d1d6a58287b5b1e5739815c6c628baa1e657.pdf)

**SOURCED** for the following structural domain. Five contiguous ASCII digits, with zero in position three. Canonical text preserves every position. Bounded to the deployed office-routing phase. NamPost regrouped offices into political regions and changed assignments. Earlier five-region descriptions do not give a current closed prefix domain. Proposed service indicators for later physical-address phases are outside this profile.

**Generation.** Generate 10000–10034, the published Khomas office range. One inclusive seeded draw is independent of the clock. A generated value can coincide with an assigned code. Assignment, address matching and deliverability are unchecked.
