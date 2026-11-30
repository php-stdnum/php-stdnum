# Turkmenistan

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="tm-passport-qualification"></a>

## Turkmen ordinary foreign passport number

**BLOCKED.** The ordinary biometric specimen identifies the visual passport number. Its seven zero positions lack an independent numbering specification for that edition. The Registry has no `tm.passport` validator or Faker.

**SOURCED for authority and document class.** Article 28 of the Migration Act distinguishes the citizen's travel passport from diplomatic and service passports. Article 29(1) states that “Паспорт гражданина Туркменистана для выезда из Туркменистана и въезда в Туркменистан (в дальнейшем - паспорт) оформляется Государственной миграционной службой Туркменистана.” PRADO dates the ordinary biometric edition to 10 July 2008. On 3 April 2013 the State Security Council recorded approval of passport models, including the citizen's travel passport. The announcement gives no serial grammar. [Foreign Ministry, Migration Act, arts. 28–29](https://mfa.gov.tm/ru/articles/79), [ordinary document TKM-AO-01001](https://www.consilium.europa.eu/prado/en/TKM-AO-01001/index.html), [State Security Council meeting](https://turkmenistan.gov.tm/ru/post/19310/zasedanie-gosudarstvennogo-soveta-bezopasnosti-turkmenistana).

**SOURCED for the specimen, UNSOURCED for the variable positions.** PRADO's 2008 SPECIMEN prints A followed by seven zeros under “Pasport № / Passport No.” It separately prints a longer AS-prefixed “Personal No.” The MRZ repeats the passport number with a filler and a separate check digit. Danske Bank's two-letter/eight-digit mask on page 11 names the **personal number**. Turkmenistan's consular registration form, item 4, asks for the travel passport or other citizenship document number in a blank field. Turkish guidance for international student records illustrates entering a Turkmen A and five digits together. It explains spacing and gives neither an ordinary edition nor a seven-digit suffix rule. [PRADO specimen, biodata recto](https://web.archive.org/web/20190320080832id_/https://www.consilium.europa.eu/prado/images/83077.JPG), [Danske Bank identifier list](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf), [Turkmen Embassy, registration form](https://ukraine.tmembassy.gov.tm/uk/attachments/62369/download), [Turkish foreign identity number application guide, pp. 1–2](https://idari.adu.edu.tr/db/ogrenciisleri/webfolders/topics/20251111135041-SYABANCKIMLIKNUMARAS-000053757340947487460810.pdf).

**Current limitation.** For an earlier book, document examiner John Mercer reports a six-digit printed number and a different perforated number with two leading letters. That observation supplies no transferable rule for the biometric book. An issuer specification or independent positional rule tied to an identified ordinary generation would permit reconsideration. Prefix allocations, suffix width and alphabet, zero handling, case, separators, national checksum and a constructive domain remain unqualified. No holder lookup was performed. [Mercer, *Errors in travel documents*, figure 4](https://platform.keesingtechnologies.com/errors-in-travel-documents/).

**Open questions**

**SOURCE_BLOCKED.** The 2008 biometric ordinary specimen displays A followed by seven zero positions, beside a separate AS personal number. Official consular instructions and the application distinguish document and personal fields. They do not establish the variability of the seven digits. [Turkmen Foreign Ministry](https://mfa.gov.tm/ru/articles/79) · [Consular form](https://ukraine.tmembassy.gov.tm/uk/attachments/62369/download)

Both JavaScript pins accept the cleaned field matching `[A-Z]{2}[0-9]{7}`. The unchanged specs exercise AB and IZ positives. The UK profile, mission instructions and Wikipedia supply no issuing specification for that pattern. Its required second letter excludes the witnessed A passport spelling. No test identifies a class or issuing generation. [Implementation](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/tm/passport.ts) · [Tests](https://github.com/koblas/stdnum-js/blob/c9b0b954ba054297733b887f875b4fefd9f8b38b/src/tm/passport.spec.ts) · [Normalization, checksum and Python coverage](../development/research.md#comparing-implementations)

**Open evidence question.** Obtain an edition-matched A-series suffix rule or a separately documented later ordinary series. Validation and native generation remain blocked.

<a id="tm-postcode-provenance"></a>

## Turkmen postcode

`tm.postcode` · `Stdnum\TM\Postcode`

`tm.postcode` identifies Turkmenistan’s domestic postal index. The UPU Turkmenistan “Postcode” sheet specifies “6 digits below locality or country name” and identifies town/province and delivery-office components. Its December 2020 home, village, box and poste restante examples include 744027, 745100, 746150 and 744005. The operator gives 744000 for its Ashgabat office, also used in the present domestic address published by Türkmenbaşy Bank. [UPU Turkmenistan, pp. 1–2](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/tkmEn.pdf) · [Türkmenbaşy Bank, head office](https://tbbank.gov.tm/page.html?lang=ru&uuid=36cbb47b-a888-4a17-8c04-1f79934c3bda)

**SOURCED.** Six contiguous ASCII digits. The box number and telephone numbers on the illustrated labels are separate fields. The sources describe the national postal administration and the modern territory. They do not justify an exhaustive prefix table or a historical Soviet-wide index policy. Current office and provincial allocation are unchecked.

**Generation.** One inclusive draw in 744000–744099 models the Ashgabat postal series. The synthetic office digits are independent of assignment and service availability.
