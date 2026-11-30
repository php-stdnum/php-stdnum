# Faroe Islands

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Faroese passport books under Danish issuing authority](#fo-passport-qualification)
- [Faroese postnummar](#fo-postnummar-provenance)
- [Faroese Vinnutal](#fo-vn-provenance)

<a id="fo-passport-qualification"></a>

## Faroese passport books under Danish issuing authority

**PARTIAL through `dk.passport`.** A Faroese resident could choose the ordinary Danish book. The historical Danish machine-readable model has an existing nine-ASCII-digit contract. PRADO also shows a nine-digit printed passport number on a Faroese machine-readable specimen. There is no separate FO selector or Faker.

**SOURCED for the authority and the choice of book.** Denmark's Ministry of Foreign Affairs distinguishes “Danske rejsepas” (§4) and “Færøske rejsepas” (§5). Section 5 permits a Danish citizen resident in the islands to choose the Danish passport. Section 4's rule “Pasnummeret indeholder 9 cifre” names the number on the Danish model introduced in March 1997. The Danish justice minister confirmed the choice of issue in a 2022 answer to Parliament. PRADO directs readers of its FRO record to Denmark and classifies the Faroese books there. The choice of book determines the supported field. Residence alone cannot identify it. [Foreign Ministry instruction, §§4–6](https://www.retsinformation.dk/eli/retsinfo/1997/21001), [Justice Ministry, answer 106](https://www.ft.dk/samling/20211/almdel/gru/spm/106/svar/1896844/2600870/index.htm), [PRADO territorial reference](https://www.consilium.europa.eu/prado/en/FRO-A-0/index.html).

**SOURCED for observations, incomplete for regional allocations.** On DNK-AO-02002, the Danish experts' ordinary Faroese model with a 1997 specimen, the field labelled “Passnummer/Pasnummer/Passport No.” contains nine digits. Document type P, state code DNK, and the following MRZ check digit occupy separate fields. This is a field-level match with the Danish representation. The earlier DNK-AO-01002 record describes FA and FB serial prefixes for different age classes. The 1997 instruction §5.1.2 distinguishes A- and B-series books during transition. Neither gives the full variable suffix. Later editions need their own formation evidence. Danske Bank’s “Faroe Islands Identifier” is a date-based personal identifier and supplies no passport positions. [1997 Faroese model and biodata card](https://www.consilium.europa.eu/prado/en/DNK-AO-02002/index.html), [older FA/FB model](https://www.consilium.europa.eu/prado/en/DNK-AO-01002/index.html), [Danish model inventory](https://www.consilium.europa.eu/prado/en/prado-documents/dnk/a/o/docs-per-type.html), [bank receiving fields](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**Input and generation.** The existing Danish parser preserves all nine digits, including leading zeros, and accepts only the bare ASCII spelling. Its national checksum status and LEXICAL_ONLY Faker retain the scope of dk.passport. There is no qualified independent Faroese serial generator, normalization rule or national checksum. Using the parser for the Danish family cannot establish a Faroese assignment, edition, or holder. The research mapping gives `fo.passport` no Registry alias. [Danish contract](dk.md#dk-passport-provenance)

<a id="fo-postnummar-provenance"></a>

## Faroese postnummar

`fo.postnummar` · `Stdnum\FO\Postnummar`

`fo.postnummar` represents Posta's three-digit domestic routing field. Posta's office directory labels the scalar “Postal Code” and identifies multiple allocations, including 100 Tórshavn, 240 Skúvoy, 388 Mykines and 766 Kirkja. The same operator prints FO-100 for inbound mail. The UPU states “Faroe Islands have a postcode system based on the ISO code alpha-2 (FO) plus 3 digits.” Its official example is FO-100 Tórshavn. **SOURCED** for three decimal positions and the international FO- presentation. Preserve all three ASCII digits in canonical text, including zeros. The parser also accepts lowercase fo- as a presentation normalization. The separated format prints the international form. [Posta, Post Offices and Postmarks](https://en.stamps.fo/information/post-offices-and-postmarks/) · [UPU Faroe Islands, December 2017](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/FROEn.pdf)

Statistics Denmark documents the earlier 38xx Danish range and calls the replacement “et selvstændigt tre-cifret system”. Posta dates the transfer of postal affairs from the Danish postal service to 1 April 1976. The operator change alone does not date the code transition. Earlier Danish four-digit codes are outside this contract. [Statistics Denmark, POSTNR](https://www.dst.dk/da/TilSalg/data-til-forskning/generelt-om-data/dokumentation-af-data/hoejkvalitetsvariable/folketal/postnr) · [Posta postal history](https://stamps.fo/information/postal-history/)

**Allocation and generation.** Posta supplies observations across islands. These are a directory snapshot, so the validator applies no first-digit or locality filter. Its structural envelope includes unused values and contributes no corroboration. A native Faker draws one integer in 100–999, an intentional nonzero-leading subset of the three-digit grammar observed in the directory. Seed and clock follow the shared contract. An output can coincide with an assigned code. Deliverability and address matching require other evidence.

<a id="fo-vn-provenance"></a>

## Faroese Vinnutal

`fo.vn` · `Stdnum\FO\Vn`

**PARTIAL.** TAKS calls the number assigned on registration in Vinnuskráin “a V-tal, which is short for vinnutal”. This register covers businesses and associations, including incorporated companies, sole proprietors and partnerships. TAKS requires a VAT-registered importing company to use its V-tal for customs clearance. The jurisdiction's OECD submission calls it the TIN for legal persons and separately identifies the personal P-number. These uses support Tax, Company, Person (sole proprietors) and Vat. A value carries no evidence about its holder or actual VAT registration. The jurisdiction uses the existing FO country scope. [TAKS business register](https://www.taks.fo/en/business/vinnuskrain/about-vinnuskrain), [TAKS customs instructions](https://www.taks.fo/en/business/customs/general-information-about-customs-duties-and-importation), [Faroe Islands TIN sheet, sections I–II](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/faroe-islands-tin.pdf)

- **Decimal representation.** **SOURCED.** The Treasury labels its supplier field V-tal and states “V-tal skal ásetast við seks tølum”. The published field validator requires exactly six ASCII decimals. Preserve every digit as entered. The Treasury prints its own V-tal in the compact six-digit form. The National Library gives its V-tal separately from the GLN and from the eight-position CVR spelling used when invoicing from Denmark. A six-digit sequence can pass even if no subject has it. A foreign invoicing field can require a different representation. [Treasury invoice](https://rokning.gjaldstovan.fo/invoice/create), [Treasury field validation](https://rokning.gjaldstovan.fo/Invoice/CreateInvoice.js), [National Library invoice instructions](https://landsbokasavnid.fo/accounting?_l=en).

- **Allocation and controls.** **SOURCED** for the jurisdiction's description “The number is a consecutive number.” **UNSOURCED** for an issuer control equation, compulsory numeric prefix, universal series bounds, grouping, or an FO prefix within the field. The OECD sheet's check digit and optional hyphen concern the nine-digit P-number. The published six-position supplier field and the observed institutional V-numbers qualify the compact contract. Neither establishes the entire historical population, and other document presentations may require transcription. No digits are stripped or padded. [Jurisdiction submission, section II](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/faroe-islands-tin.pdf), [Treasury invoice](https://rokning.gjaldstovan.fo/invoice/create).

- **Separate registrations.** **SOURCED.** TAKS provides a special V-tal for certain sports-club wage transfers. The possibility of more than one registration precludes a universal one-number-per-employer claim. The published guidance gives no alternate grammar for such numbers. No holder type, employment status, VAT status, or historical allocation is decoded. [TAKS special V-tal](https://www.taks.fo/en/business/vinnuskrain/v-tal-registration-for-sports-club-assistants).

The Treasury and the National Library provide institutional reality examples. No private registration was queried. Synthetic fixtures exercise leading zeros, both boundary widths, non-ASCII digits and rejection of adjacent personal and foreign presentations. The reviewed sources designate no reserved, nonassignable test range. String conversion and JSON return canonical text. Select the masked format for display.

The LEXICAL_ONLY Faker draws 0–999999 and pads to the Treasury’s six-digit supplier field. TAKS’s consecutive V-tal allocation does not provide a local next-free value. This fixture exercises the field without importing the personal P-number control or querying a business register.
