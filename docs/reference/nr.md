# Nauru

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="nr-postcode-provenance"></a>

## Nauru ordinary-mail postcode

`nr.postcode` · `Stdnum\NR\Postcode`

**Accepted, bounded to ordinary addressing.** Naoero Postal Services Corporation is the local operator. In February 2019 it requested that inbound items use its new postcode after the district. The UPU witnessed the launch. Its August 2026 Naoero profile covers home delivery and post-office collection of parcels, states “The sole postcode for Naoero is NRU68” and prints the same field in the operator’s own Aiwo address. The letters identify the country and the digits recall the year of independence. District names carry the local routing information. A checkout can validate the actual local field without accepting every string of three letters and two digits. [UPU Naoero, August 2026](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/nruEn.pdf) · [UPU launch account](https://www.upu.int/en/News/2019/5/UPU-Director-General-reinforces-support-for-small-island-development) · [USPS, notice of UPU circular 38](https://about.usps.com/postal-bulletin/2019/pb22517/html/updt_004.htm)

**Service boundary.** The operator recorded a separate postcode, NRU70, for Business Supply on 2 April 2021. Nauru Airlines’ Frigate instructions show NRU68 alongside the Australian collection address’s own postcode. The receiving service determines which instruction applies. The ordinary-address selector cannot validate freight products or pre-2019 addresses. Treating the two literals as interchangeable could put a consignment on the wrong service. [Naoero Postal Services Corporation annual report 2020–21, pp. 7 and 40](https://naurufinance.info/wp-content/uploads/2023/11/Nauru-Post-Annual-Report-2020-2021-Final-1.pdf) · [Nauru Airlines, Frigate addressing](https://www.nauruair.com/about-us/news-hub/nauru-post-services)

**SOURCED.** `nr.postcode` accepts the single contiguous field NRU68. ASCII lowercase is accepted on input. Raw and separated formats both preserve NRU68. A well-formed NRU plus two other digits fails with InvalidComponent. The country prefix and the fixed value together supply lexical evidence only. Its native Faker initializes the usual seed, takes zero local draws and returns NRU68 for every seed and clock. This reproduces the published value and says nothing about a recipient or deliverability. [Postal routing](routes.md#postal-routing)
