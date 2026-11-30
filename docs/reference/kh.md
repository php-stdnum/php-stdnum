# Cambodia

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="kh-passport-provenance"></a>

## Cambodian ordinary passport, two N-series widths

`kh.passport` · `Stdnum\KH\Passport`

**PARTIAL / FORMAT_ONLY.** `kh.passport` accepts uppercase ASCII N followed by seven or eight ASCII digits. The compact spelling preserves leading zeros and uses no separators. Its **LEXICAL_ONLY** Faker fixes N0 and draws seven decimal digits.

**SOURCED for the document and observed series.** The General Department of Identification in the Ministry of Interior issues the regular maroon passport. The Ministry of Foreign Affairs and International Cooperation's circular 2829 MFA-IC/LC6, dated 6 November 2019, identifies “the following Cambodian Ordinary passports” and labels separate “Passport N°” and “Date of Issue” columns. Three entries issued in 2013–14 show N and seven digits. Ten issued in 2015–18 show N and eight digits, including the zero immediately after N. These are numbers of completed, subsequently cancelled passports. Applications, the numbered circular itself and the national ID used to apply carry separate references. The receiving authority also identifies official and diplomatic passports separately. [Ministry circular, p. 1](https://docs.voanews.eu/en-kh/2019/11/07/11ac026a-c4cc-4830-b7a9-7fd96ee9d515.pdf), [State Department, Cambodian passports](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Cambodia.html).

**CORROBORATED for variable positions and lexical construction** (`kh-passport-ordinary-n-series`). Danske Bank's “Cambodia Passport Number” row gives `X9999999 or X99999999`. The issuer's N forms give both of those masks an ordinary-passport counterpart. The eight-digit receiving mask supports the full decimal width. Fixing N0 for the Faker also retains the initial zero shared by the longer published examples. Synthetic fixtures can change digits and test the two adjacent excluded widths without copying any published number. An MRZ check digit, filler or separate manufacturing mark has no part in the standalone field. [Receiving formats, p. 2](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED for exhaustive allocations and edition cutovers.** The dates bound the observations, without establishing when either width became mandatory or ceased. The current administration's procedures and validity periods do not supply a later serial allocation, another letter or a national check digit. The Cambodian visitor pass concerns arriving travellers. The migrant-worker travel-document template supplies no additional ordinary passport family. Unassigned strings can match and genuine series beyond the evidence can fail. No holder lookup was made. String conversion and JSON return canonical text. Select the masked format for display. [Cambodia's General Department of Immigration on the visitor pass](https://www.information.gov.kh/articles/163112), [Sub-Decree 12, worker travel document](https://lib.ncdd.gov.kh/storage/app/public/library_backend/CAT_14779_1/Sub%20Decree%2012-Letter%20and%20Working%20Abroad.pdf).

<a id="kh-postal-code-provenance"></a>

## Cambodian postal code

`kh.postal_code` · `Stdnum\KH\PostalCode`

Cambodia’s UPU country sheet labels its field “Postcode” and specifies “6 digits to the right of the locality or province name”. The diagram divides it into successive province, district/municipality and commune pairs, while the address examples print the full six digits together. The ministry’s signed Prakas 77 of 30 December 2025 lists “Postal Area” and the postal code in its appendix. Its first table page gives Banteay Meanchey Province 010000, Mangkul Bourei District 010200 and Banteay Neang Commune 010201. **SOURCED** for six contiguous ASCII digits including significant zeros. [UPU country sheet](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/khmEn.pdf) · [Ministry of Post and Telecommunications, Prakas 77, appendix p. 1](https://file.go.gov.kh/mptc/prakas-postal-codes.pdf)

**Contract and limits.** `kh.postal_code` accepts the structural field at the published levels. The 2018 UPU sheet already used six positions. Earlier five-digit forms, precise historic cutover and assignment changes between editions are unqualified. Region, district and commune issuance are unchecked. The lexical Faker pads a draw from 10000–259999, limiting its province pairs to 01–25 while leaving the remaining digits synthetic.
