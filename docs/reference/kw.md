# Kuwait

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="kw-postcode-provenance"></a>

## Kuwaiti postcode

`kw.postcode` · `Stdnum\KW\Postcode`

`kw.postcode` covers the Kuwaiti postal-routing field. Kuwait’s Ministry of Communications publishes separate “Postal Code by P.O. Box” and “Postal Code by Block Number” tables. The UPU names the routing field “Postcode” and specifies “5 digits to the left of the locality name.” Its examples distinguish P.O. box 48001 from postcode 54551, and parcel/block 4 from postcode 54404. The Public Authority for Industry distinguishes its Safat and Shuaiba box numbers from codes 13047 and 65451. [UPU Kuwaiti addressing sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/kwtEn.pdf) · [Ministry of Communications postal code tables](https://www.moc.gov.kw/en/important-links?tab=2) · [Public Authority for Industry letterhead](https://pai.gov.kw/documents/20121/42322/2-2015.pdf/5c3e2081-9bc3-3275-071d-e3ddcb32e336?t=1664096698657) · [KDIPA investor guide, government contacts](https://kdipa.gov.kw/wp-content/uploads/2022/08/Investment-Guide-Booklet_-Final-Version4-2.pdf)

**Scope.** SOURCED for the five-position delivery postcode in the identified box and block systems. Preserve all digits, including leading zeros. The generator and parser do not infer a code from a block or a P.O. box. The investment authority’s guide prints Safat 13001 in one address and labels a six-digit 130001 in another. The material does not establish an additional postal series or justify silently truncating a digit. Separate office numbers, the status of atypical directory entries and alternative widths remain unqualified. A five-digit value can pass without an allocation.

**Generation.** 54401–54409, a lexical subset around the published Al-Sabbahiya block postcode. The generator uses a single inclusive uniform draw and ignores the clock. Generated text can coincide with an assigned postcode. Assignment, address matching and deliverability remain unchecked.
