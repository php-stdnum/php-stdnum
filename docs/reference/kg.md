# Kyrgyzstan

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="kg-postcode-provenance"></a>

## Kyrgyz postcode

`kg.postcode` · `Stdnum\KG\Postcode`

`kg.postcode` identifies the national postal-routing field. The UPU identifies the Kyrgyzstan “Postcode” as “6 digits to the left of the locality name”. Urban, rural and box examples include 720001, 722300 and 720028. In a September 2026 interview, Kyrgyz Post’s postal services chief states “новые и ранее действовавшие почтовые индексы используются параллельно” (both systems are in parallel use). The report pairs 720040 and C0040 for Parliament. [UPU, March 2019](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/kgzEn.pdf) · [Kyrgyz Post interview, 14 September 2026](https://kaktus.media/doc/553242_indeksy_v_kyrgyzstane_obnovilis._kak_yznat_kakoy_indeks_y_vashego_mestojitelstva.html)

**SOURCED** for the following structural domain. Six contiguous ASCII digits for the conventional office index. Canonical text preserves every position. Bounded to the six-digit system still in use. The operator reports letters for regions in the newer scheme, but one paired address does not establish its complete alphabet, positions or conversion. Office membership and the new alphanumeric route remain unchecked.

**Generation.** Generate 720000–720099, a Bishkek office subset of the six-position series. One inclusive seeded draw is independent of the clock. A generated value can coincide with an assigned code. Assignment, address matching and deliverability are unchecked.

<a id="kg-passport-qualification"></a>

## Kyrgyzstan ordinary passport numbers: generation-specific source block

**Source gap.** No `kg.passport` production validator,
Faker or registry entry is introduced. The acquired material establishes the
international ordinary book's identity and several generations, but does not
establish a complete exact lexical construction for any proposed country scope.
This is a bounded acquisition/qualification result, not a statement that an
issuer numbering specification does not exist.

**Sources and identifier identity.**

1. **Historical 2006 ordinary book — official specimen, not a full grammar.**
   The Eurasian Economic Commission's acquired
   [Kyrgyz document descriptions](https://eec.eaeunion.org/upload/medialibrary/8d3/docs_kr.pdf)
   identify the section as “Общегражданский паспорт гражданина Кыргызской
   Республики” and explicitly describe its foreign-travel purpose. The section
   cites Government Resolution 787 of 10 November 2006. Paragraphs 4–6 identify
   the printed/perforated passport number, biodata field, separate personal
   number and MRZ. The actual page 9 **SPECIMEN**, rendered and visually read,
   displays **AC000002**: two Latin letters and **six** decimal digits. The MRZ
   has a filler after this eight-character number, followed by a separate
   control digit. Neither filler nor control belongs to the national number.

 The six-digit observation is **CORROBORATED specimen evidence**; it does not
   establish all prefixes, width exceptions, the complete alphabet or a serial
   progression. The same PDF separately describes 2004/2017 ID cards. Its
   Latin-letter/Arabic-digit statement for the ID card cannot source a passport
   grammar. A printed specimen, rather than web/OCR extraction, was inspected
   before rejecting the tempting two-letter/seven-digit assumption.

2. **2020 ordinary book — identity sourced, exact construction unqualified.**
   [Resolution 142 of 12 April 2021](https://cbd.minjust.gov.kg/158172/edition/1288600/ru)
   concerns the 2020 ordinary international passport. Its adoption and class
   were corroborated through the
   [published legal record](https://base.spinform.ru/show_doc.fwx?rgn=132048)
   and [legal-text reproduction](https://aqlex.ai/doc/158172). The latter's
   paragraph 7 delegates descriptions and specimens to the competent population
   registration authority. The inspected records do not supply an exhaustive
   alphabet, prefix allocation or serial-width rule. The acquired Spinform HTML
   limits the complete text behind paid access; no unseen annex is treated as
   obtained evidence.

3. **2023 and 2025 generations were investigated independently.**
   [Resolution 167 of 12 April 2024, Appendix 2](https://cbd.minjust.gov.kg/230005114/edition/6902/ru)
   identifies the 2023 international ordinary book; its
   [issuing-ministry guidance](https://digital.gov.kg/chavo-pasport/obyazatelno-li-podlezhat-obmenu-pasporta-obrazcza-2004-goda-vydannye-na-bessrochnyj-srok/)
   distinguishes it from ID cards and from the older books. The government-hosted
   [2025 Appendix 2 PDF](https://www.gov.kg/files/news/froala/7a454bc2d4b365f0aaef4a222b865e77aefeebe0.pdf)
   names “Общегражданский паспорт гражданина Кыргызской Республики образца
   2025 года”; paragraph 9 lists “номер документа” separately from personal
   identification number and MRZ. It was actually acquired and read:
   138,903 bytes, SHA-256
   `0042afe05f903278f2624b1d2937d54df0a2847a749d5e6a6b41f6dec03ac08f`.
   The [official government adoption page](https://www.gov.kg/ru/npa/s/4698)
   separately identifies Resolution 508 of 20 August 2025 and Appendix 2 for
   that model; its 31,964-byte original HTML was subsequently acquired and read,
   SHA-256 `76b07e0f14944c6a62ff3e500a83d1e88a09b2d70e066621d4f59bb9b06c871e`.
   The
   [official legal register](https://cbd.minjust.gov.kg/230031936/edition/37828/ru)
   independently identifies the same Appendix 2. Neither text supplies the missing
   exact number construction. No older grammar is transferred to these models.

4. **Secondary seven-digit claim does not cure the gap.**
   A [Kyrgyz lawyer's passport question](https://zakon.kg/question/seriya-i-nomer-zagranpasporta-kyrgyzskoj-respubliki/)
   gives PE0000000 and a seven-digit body. That is a secondary contemporary
   illustration, not an issuer formation rule, a complete prefix list or proof
   of all 2020/2023/2025 allocations. It does not override the separately
   inspected 2006 six-digit specimen. Generic websites that conflate internal
   documents, ID cards, PE numbers and all generations are not authority rules.

**Costs, residual gaps and next prerequisite.**

The exact all-generation alphabet, widths, compulsory prefixes, zero policy,
exceptional allocations and independently constructive Faker remain
**UNSOURCED/unqualified**. `AC[0-9]{6}`, `PE[0-9]{7}` and
`[A-Z]{2}[0-9]{6,7}` are not inferred from isolated specimens. A single AC
example does not establish AC as a compulsory series, and broadening a union
would still invent accepting policy. AN/ID domestic card numbering and the
personal identifier are separate subjects.

Blocking leaves genuine Kyrgyz international numbers unsupported. Shipping an
inferred envelope could both accept wrong classes/allocations and reject
genuine historical or later values. Obtain an issuer construction clause or
independent, generation-matched full lexical description plus qualified
constructive subset before adding the contract. The 2006 specimen must remain
an eight-character counterexample to blanket nine-character claims.

No personal issued-population reality oracle was used or obtained. Published
specimens do not establish false-negative freedom. No assertion is made about
issuance, authenticity, assignment, nonassignment, uniqueness, holder identity,
status, expiry or travel eligibility. Source originals remain in the private
library; no real holder records enter public fixtures.

**Open questions**

**SOURCE_BLOCKED.** The Justice Ministry’s October 2020 proposal illustrates a printed PE/seven-digit number. The December registration-service images show unpersonalized stock. State coverage confirms first issuance on 27 May 2021. Neither the final stock photographs nor the launch record verifies the printed PE field on an adopted personalized book. Danske’s Kyrgyz passport mask XX9999999 independently supports seven decimal positions. A 2024 legal-advice example also gives PE/seven while quoting the 2020 model’s field list. The 2006 government AC specimen has six digits. The adopted 2023 and 2025 texts name the document number without specifying its syntax. [Justice Ministry proposal, October 2020](https://ru.sputnik.kg/20201014/kak-budut-vyglyadet-novye-pasporta-kyrgyzstancev-foto-1050064996.html) · [Registration Service stock, December 2020](https://ru.sputnik.kg/20201215/kyrgyzstan-pasport-grs-obrazets-1050784216.html) · [State agency, first issuance](https://ru.archive.kabar.kg/news/grs-vydala-pervyi-biometricheskii-zagranpasport-grazhdanina-kr-novogo-obraztca/) · [Danske, p. 6](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf#page=6)

**Open evidence question.** A readable adopted PE ordinary biodata page or issuer instruction linking PE/seven to the issued 2020 model can resolve this narrow gap. The 2006 and 2023/2025 cases require their own serial evidence. Validation and native generation remain blocked.
