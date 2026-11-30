# Jordan

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="jo-postcode-provenance"></a>

## Jordanian postcode

`jo.postcode` · `Stdnum\JO\Postcode`

`jo.postcode` covers the Jordanian postal-routing field. The UPU masthead names the Jordan Post Company and the “Postcode” field. Its specification is “5 digits to the right of the locality name.” The diagram labels region, department, zone, sector and unit. The sheet uses 11937 and gives 11190 for Jordan Post itself. In its notification to the UN Secretary-General, Jordan’s Ministry of Justice explicitly labels “P. O. Box 6040” and “Postal Code 11118” as distinct fields. Jordan Post’s government data catalogue describes a separate postal-code column for the post offices in each governorate. [UPU Jordanian addressing sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/jorEn.pdf) · [Jordan notification, UN Treaty Series vol. 2763, p. 111](https://treaties.un.org/doc/Publication/UNTS/Volume%202763/volume-2763-A-42146.pdf) · [Jordan Post, government office dataset](https://opendata.gov.jo/en/dataset/jordan-post-offices-1661-2023)

**Scope.** SOURCED for five contiguous ASCII digits in the mailing field. Significant zeros remain in structural inputs. A district, office, box assignment, individual address and linked digital mailbox cannot be verified from the five-digit string. The older sheet and office data do not establish a closed grammar of region or office allocations.

**Generation.** 11100–11199, the Amman family containing 11118 and 11190. The generator uses a single inclusive uniform draw and ignores the clock. Generated text can coincide with an assigned postcode. Assignment, address matching and deliverability remain unchecked.
