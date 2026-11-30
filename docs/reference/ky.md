# Cayman Islands

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="ky-postcode-provenance"></a>

## Cayman Islands postcode

`ky.postcode` · `Stdnum\KY\Postcode`

`ky.postcode` identifies the postal routing field of the named administration. The February 2019 UPU profile calls this the Cayman Islands “Postcode”. Its prose says “7 digits”, but its labelled diagram identifies KY as the country, one digit as the island and four as the section. The same sheet explicitly assigns Grand Cayman 1, Cayman Brac 2 and Little Cayman 3. Its KY1-1103 and KY1-1600 examples distinguish the section from the box number. The government prints KY1-9000 and its e-government directory identifies CIPS as the operator. The parser folds ASCII case while presentation follows the uppercase mailing instruction. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/cymEn.pdf) · [Cayman Islands government address](https://gov.ky/en/contact-us) · [Cayman Islands Postal Service](https://my.egov.ky/web/myegov/w/cayman-islands-postal-service)

**SOURCED.** KY, island digit 1–3 and four ASCII digits. Accept compact text or a hyphen after the island. Print uppercase with the hyphen. Section and box allocation are unchecked. Street-only delivery is outside the ordinary box route. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 0 through 99 using the template `KY111%02d`. Generates the Grand Cayman section subset. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
