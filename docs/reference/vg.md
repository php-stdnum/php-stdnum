# Virgin Islands, British

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="vg-postcode-provenance"></a>

## British Virgin Islands postcode

`vg.postcode` · `Stdnum\VG\Postcode`

`vg.postcode` identifies the postal routing field of the named administration. The February 2007 UPU “Postcode” profile dates the British Virgin Islands Post system to October 2006 and defines “4 digits to the right of the locality name and preceded by ‘VG’”. The Inland Revenue Department still publishes VG1110 for its Tortola mailing address and VG1150 for Virgin Gorda. The current addresses corroborate use, without providing an exhaustive formation rule for the four delivery-area digits. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/vgbEn.pdf) · [Government of the Virgin Islands, Inland Revenue mailing addresses](https://gov.vg/inland-revenue-department)

**SOURCED.** VG immediately followed by four ASCII digits. Canonical prefix is uppercase. BVI Post office and collection-area routing only. US Virgin Islands ZIP codes and home delivery are separate. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 0 through 99 using the template `VG11%02d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
