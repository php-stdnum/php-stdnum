# Bahrain

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="bh-postcode-provenance"></a>

## Bahraini postcode

`bh.postcode` · `Stdnum\BH\Postcode`

`bh.postcode` represents the numerical routing element printed after the locality. The UPU names the “Postcode” and states “Valid postcodes range from 1XX to 12XX.” Its examples give Manama 317 and Riffa 926. Three or four ASCII digits, with an unpadded region or municipality from 1 to 12 followed by two digits, are **SOURCED**. Region-table corroboration reflects only that prefix check. [UPU Bahrain, January 2024](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/bhrEn.pdf)

Bahrain’s government postal directory prints Manama 315 and Hamad Town 1212. The national building-permit system shows an address with Block 315 in Manama and a separate P.O. box. The local block occupies this address position. The road number, building number and P.O. box form distinct address fields. Structural admission does not establish block allocation or geographic matching. [Government postal service centres](https://www.bahrain.bh/wps/portal/en/BNP/ServicesCatalogue/GSX-UI-PServiceDetails?psID=2449) · [Benayat, Manama address fields](https://www.benayat.bh/building-permits/public/engineering-office/217)

**Generation.** One uniform draw from 100 through 1299 generates the lexical interval, including potentially unallocated blocks. Both widths use the ordinary unpadded decimal rendering.

<a id="bh-vat-provenance"></a>

## Bahraini VAT account number

`bh.vat` · `Stdnum\BH\Vat`

**PARTIAL.** The National Bureau for Revenue (NBR) issues a VAT account to the registered taxable person. Its registration guide states that the certificate “includes the VAT account number”. The holder may be a natural or legal person. The NBR can also register a group of eligible legal persons, which has its own account. VAT is the issuing purpose and Tax is the corresponding broader facet. Bahrain introduced VAT on 1 January 2019 with phased registration during that year. [NBR VAT Registration Guide 1.9, §§2, 5–6](https://nbrproduserdata-ir.s3.eu-west-1.amazonaws.com/media/vsD48p7xRy25e2vSkO0BmmNuSH29t8lDq0KywS2f.pdf)

- **Complete representation.** **SOURCED.** The National Portal's NBR bill-payment guide names the VAT account and gives its width: “رقم حساب القيمة المضافة: يتكون من 15 رقما”. The adjacent twelve-digit field is the invoice number. On the NBR certificate the VAT account consists of fifteen contiguous decimal digits. The parser accepts that ASCII spelling and preserves every position including leading zeros. A country prefix, separators and a shorter reporting identifier fall outside the field. Other local numeral representations have not been qualified. [NBR service guide, p. 3](https://www.bahrain.bh/wps/wcm/connect/40ed165f-6de5-4699-976d-1206740074b5/VAT%2BBill%2BPayment%2BService.pdf?CACHEID=ROOTWORKSPACE-40ed165f-6de5-4699-976d-1206740074b5-oDTPLhQ&MOD=AJPERES).

- **Short account field.** **SOURCED, specific to the guide.** Registration Guide 1.8 describes the full certificate account as the number “the first 10 digits of which are the VAN”. Version 1.9's group workflow requests a member's VAT account and populates a TIN field. Neither shortened reporting field constitutes the complete registration identifier. [Guide 1.8, p. 14](https://nbrproduserdata-ir.s3.eu-west-1.amazonaws.com/media/QK8MkHQJPlv8z7iOobCvjTwtL2EYHLOkIqYhy3cs.pdf) · [Guide 1.9, §6](https://nbrproduserdata-ir.s3.eu-west-1.amazonaws.com/media/vsD48p7xRy25e2vSkO0BmmNuSH29t8lDq0KywS2f.pdf).

- **Prefix, suffix and control.** **CORROBORATED** for the observed 20, 21 and 22 series. A 2020 NBR group certificate prints separate full accounts for the corporate representative, group and incorporated member. **UNSOURCED** for exhaustive series, fixed suffixes, an all-zero exclusion or a Luhn rule at any position, including within the 20 series. Neither registration guide nor the payment specification supplies that arithmetic. Rejecting another series or a different tenth digit could exclude an issued account. Unallocated and mistyped accounts can pass. [NBR group certificate published by National Finance House, pp. 1–2](https://www.nfh.com.bh/MediaHandler/GenericHandler/Documents/VAT_Certificate20.pdf).

The offline issuance corpus records those three institutional fields from a dated certificate. No registration or status enquiry ran. There is no qualified reserved generation range, exhaustive series history or current allocation test. Public boundary vectors are synthetic. String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence.

The LEXICAL_ONLY Faker fixes the witnessed 20 prefix and draws seven then six zero-padded decimal positions for the complete 15-digit NBR certificate field. The 2020 certificate provides the prefix evidence. The suffixes are synthetic. The sample conveys no VAN, holder classification, group status or check calculation.
