# Western Sahara

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="eh-postal-operator-coverage"></a>

## Western Sahara postal routing coverage

**Existing-system coverage, limited to the documented operator route.** DHL Paket’s destination table places its Western Sahara service on the route whose delivery partner is Barid Al-Maghrib – Poste Maroc. The international UPU survey includes Western Sahara as a destination. The operator identity and the scope of this individual service establish a bounded coverage mapping. [DHL Paket destination and delivery partners](https://www.dhl.de/dam/jcr%3Aa995f7c6-8814-42da-be37-9ed31c809376/dhl-paket-international-infoblatt-destinationen-en.pdf) · [UPU addressing survey](https://www.upu.int/getmedia/d3a74ae8-f1f2-4c1a-ac1d-e2ef7e992159/General-Addressing-Issues)

For addresses using the Barid Al-Maghrib postcode field, the existing `ma.code_postal` selector already accepts its five canonical digits and supplies a native structural Faker. The operator’s own specification and ma.code_postal define that field. The carrier route supplies no distinct EH issuing field or evidence of comprehensive geographic service. No new validator, Faker or country alias is justified by that route. Any further administration would require its own verified field and operational scope. [Barid Al-Maghrib, structure du code postal](https://www.codepostal.ma/code_postal.aspx) · [Moroccan code postal](ma.md#ma-code-postal-provenance)
