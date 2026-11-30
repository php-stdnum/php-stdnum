# Guyana

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="gy-passport-provenance"></a>

## Guyanese ordinary passport number, machine-readable R series

`gy.passport` · `Stdnum\GY\Passport`

**PARTIAL / FORMAT_ONLY.** `gy.passport` recognises uppercase R and seven ASCII digits on the ordinary machine-readable model catalogued from May 2014. The **LEXICAL_ONLY** Faker uses this fixed letter and seven decimal positions, including initial zeros.

**SOURCED for issuer and generation.** The Central Immigration and Passport Office issues passports under the Chief Immigration Officer. The State Department treats emergency travel certificates separately. PRADO classifies GUY-AO-02001 as the ordinary Guyanese “PASSPORT”, with first issue recorded as 25 May 2014. The labelled data-page photograph carries a specimen issue date earlier in 2014. The catalogue date identifies the model without proving an allocation cutoff. [State Department, Passports & Other Travel Documents](https://travel.state.gov/content/travel/en/us-visas/Visa-Reciprocity-and-Civil-Documents-by-Country/Guyana.html), [PRADO GUY-AO-02001](https://www.consilium.europa.eu/prado/en/GUY-AO-02001/index.html).

**CORROBORATED for the R family and lexical construction** (`gy-passport-ordinary-series`). PRADO's biodata page labels “PASSPORT NO./PASAPORTE NO.” and shows R followed by seven decimal positions, the first zero. P and GUY occupy separate type and country fields. The MRZ repeats the eight-character visual number, followed by filler and a check digit. Danske Bank independently names “Guyana Passport Number” and specifies `X9999999`. This corroborates the variable decimal suffix for the witnessed R prefix. The library preserves all digits. It accepts the uppercase compact field without spaces, punctuation or an appended MRZ control. [PRADO biodata page](https://web.archive.org/web/20250101id_/https://www.consilium.europa.eu/prado/images/241661.jpg), [receiving format, p. 5](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf).

**UNSOURCED for other families and the electronic issue.** The High Commission documented the ten-year electronic rollout in February 2025. Its photograph of the 2024 Series shows a TB marking on the title page of a clearly marked test book. That page does not identify an assigned visual passport-number field. Government issuance figures in 2026 confirm actual electronic rollout without specifying a serial grammar. Other letters, official and diplomatic series, older handwritten formats, comprehensive R allocation dates, office codes, punctuated spellings and a national checksum remain unqualified. A genuine book from another family can fail, while an invented R number can pass. No holder-level reality check was made. String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence. [High Commission launch notice](https://www.guyana-hc-south-africa.co.za/2025/02/10/10-year-guyanese-passport-launched-with-electronic-features/), [published test-book title page](https://dpi.gov.gy/wp-content/uploads/2025/02/passport.jpg), [Department of Public Information, 2026 issue figures](https://dpi.gov.gy/more-than-55000-e-passports-issued-in-first-half-of-2026/).

<a id="gy-postcode-provenance"></a>

## Guyanese postcode

`gy.postcode` · `Stdnum\GY\Postcode`

**Accepted with a P.O. box limitation.** `gy.postcode` identifies the routing field used by the Guyana Post Office Corporation (GPOC). Under “Postcode type and position” the August 2025 country sheet specifies “7 digits below the locality name”. GPOC's March 2026 explanation breaks the field into region, locality, district, post office and sub-locality, with widths 1, 1, 1, 2 and 2. Its address example uses 2210201. GPOC recommends using a postcode and directs customers to a village/area lookup. This establishes operational use without a claim of universal assignment. [UPU Guyana, pp. 1–2](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/guyEn.pdf) · [GPOC coding method](https://guypost.gy/understanding-postcodes-in-guyana/) · [GPOC usage and lookup](https://guypost.gy/understanding-postcodes/)

**SOURCED.** Seven contiguous ASCII digits with no internal separators. The UPU home, rural and private-bag examples include 4130106, 4212501 and 4130105. Its box example labels 413018 as the postcode, conflicting with both formation descriptions. Six-digit box routing remains unqualified. Adding a digit to that specimen or treating every six-digit string as a postal field could misroute mail. No component-to-place or digital-address lookup is performed.

**Generation.** One inclusive draw in 2210200–2210299 varies the last two digits under GPOC’s example office prefix. The results have structural meaning only.
