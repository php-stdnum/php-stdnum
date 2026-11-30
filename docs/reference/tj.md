# Tajikistan

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="tj-passport-provenance"></a>

## Tajik ordinary foreign passport, nine-digit numeric profile

`tj.passport` · `Stdnum\TJ\Passport`

**PARTIAL / FORMAT_ONLY.** `tj.passport` accepts exactly nine ASCII decimal digits in the compact field. Its **LEXICAL_ONLY** Faker draws nine decimal digits in order. Leading zeros retain their positions. The profile accepts no separators.

**SOURCED for identity and authorities.** The Ministry of Foreign Affairs identifies the “ordinary passport” issued under Resolution 294 of 27 May 2020. The Ministry of Internal Affairs, the Ministry of Foreign Affairs and diplomatic missions issue it. The domestic citizen passport is one of the documents used to apply. The regulation distinguishes the ordinary foreign passport, service passport, diplomatic passport and return certificate. Tajikistan's report to the UN identifies the electronic foreign passport forms under Resolution 16 of 25 January 2010. [Consular Department, obtaining an ordinary passport](https://consular.tj/en/pages/passport-obtain-inside/), [Resolution 294, issuance rules §1](https://mmih.adlia.tj/SEARCH/DocumentView?DocumentId=136446), [national report on migration, p. 4](https://migrationnetwork.un.org/sites/g/files/tmzbdl416/files/docs/tajikistan_voluntary_gcm_review_eng.pdf).

**CORROBORATED for width, alphabet and lexical construction** (`tj-passport-ordinary-numeric`). The German Embassy in Dushanbe's September 2019 worked example shows a fictional identity on a Tajik P passport. Arrow 4 maps the printed passport-number field to “Passnummer” on its visa appointment form. Both show nine digits. P and TJK occupy separate fields. The MRZ and perforation are outside the indicated field. Danske Bank independently labels its receiving field “Tadjikistan Passport Number” and specifies `999999999`. The mask supports nine variable decimal positions. The illustrated initial digit supplies no allocation constraint. Synthetic positives preserve all nine positions, including a leading zero. One fewer or one extra digit and an appended MRZ digit fall outside this profile. [German Embassy, annotated passport and corresponding entry](https://duschanbe.diplo.de/resource/blob/2243624/e60fb5deb93fc1b35d1049b934eff230/beispiel-terminvergabe-de-data.pdf), [receiving formats, p. 10](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED for all-edition coverage.** The earlier issuance rules under Resolution 203 of 2 April 2009, §24, directed officials to enter the series and number corresponding to the letter and digits perforated through the pages. That passage gives no width or ordinary series letter. The 2019 illustration and bank mask support the numeric profile independently. Neither establishes an exclusive historical or current allocation, office code, or national checksum. Receiving-format matches can include unissued strings. An earlier lettered field can fail. No holder reality check was performed. String conversion and JSON return canonical text. Select the masked format for display. [Earlier MFA issuance rules, §24](https://www.mfa.tj/ru/main/view/106/pravila-vydachi-zagranichnykh-pasportov-soderzhashchikh-elektronnye-nositeli-informatsii-i-svidetelstv-na-vozvrashchenie-v-respubliku-tadzhikistan-grazhdanam-respubliki-tadzhikistan), [Resolution 294 and replacement of the 2009 rules](https://mmih.tj/Search/DocumentView?DocumentId=136502).

<a id="tj-postcode-provenance"></a>

## Tajik postcode

`tj.postcode` · `Stdnum\TJ\Postcode`

`tj.postcode` identifies the routing index of Tajik Post. In the September 2019 country sheet, “Postcode type and position” specifies “6 digits to the left of the locality name.” The diagram identifies republic/province, district and post office with a Garm example of 735450. The operator gives its address as 734012 Dushanbe. Tajik Post’s office table labels the code “Индекс”, including 735140 and 736000. The government procurement register also publishes local addresses with 734025 and 735180. [UPU Tajikistan](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/tjkEn.pdf) · [Tajik Post, offices](https://tajikpost.tj/ru/%D0%BE%D1%82%D0%B4%D0%B5%D0%BB%D0%B5%D0%BD%D0%B8%D1%8F/) · [Government procurement register](https://www.eprocurement.gov.tj/tj/register/kzoreg?page=2)

**SOURCED.** Six contiguous ASCII digits. The qualifying sources name the national operator and its destination offices after independence. Neither the UPU coding diagram nor a list of current offices proves a permanent national prefix or validates the assignments of a former union-wide network. Other countries’ assignments or unallocated strings can share this shape.

**Generation.** One inclusive draw in 734000–734099 retains the Dushanbe prefix used by the current office. No issuance or delivery claim attaches to a generated value.
