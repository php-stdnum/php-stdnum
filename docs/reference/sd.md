# Sudan

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="sd-postcode-provenance"></a>

## Sudanese postcode

`sd.postcode` · `Stdnum\SD\Postcode`

`sd.postcode` identifies Sudan’s postal-routing field. The UPU Sudan sheet’s “Postcode type and position” is “5 digits above locality name”. It distinguishes region, postal zone, exchange centre and office from the P.O. box and prints 11111 in the postal administration’s address. Because that sheet predates South Sudan’s independence, the later Pan African Postal Union directory matters. It lists Sudan’s postal regulator and national operator in Khartoum with postcode 11111. The regulator’s 2023 signed filing with the ITU prints the same field independently of the box. [UPU, Sudan, July 2003](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/sdnEn.pdf) · [PAPU, Sudan operator and regulator](https://addresslist.upap-papu.post/sudan.php) · [Sudanese TPRA, letterhead, January 2023](https://www.itu.int/en/ITU-R/space/plans/Documents/Res559%20Part%20B%20submissions/I-2023-001787_SDN_19012023.pdf)

**SOURCED.** Five contiguous ASCII digits, with each position retained in storage and presentation. Country scope is SD. Region, office assignment and routing within contemporary Sudan remain unchecked. In April 2026 SudaPost reported renewal of its operating licence. USPS lists Sudan among its destinations with suspended U.S.-origin mail acceptance in November 2026. The lexical contract makes no claim about current domestic or international service to a destination. [SudaPost, licence renewal](https://sudapost.sd/wp/2026/04/08/elementor-7936/) · [USPS, international service suspensions](https://about.usps.com/newsroom/service-alerts/international/welcome.htm)

**Generation.** One inclusive draw in 11100–11199 stays within the documented Khartoum prefix. The final positions vary lexically. Synthetic codes may coincide with assigned codes and do not locate an address.
