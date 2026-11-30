# Kosovo

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="xk-passport-qualification"></a>

## Kosovo ordinary passport numbers: architecture and source

`xk.passport` · `Stdnum\XK\Passport`

**PARTIAL / FORMAT_ONLY.** `xk.passport` accepts uppercase P followed by eight contiguous ASCII digits on the historical biometric ordinary books described below. Leading zeros are significant. The native LEXICAL_ONLY Faker fixes P and draws eight digits.

`Iso::XK` represents the single user-assigned jurisdiction. Its `isOfficiallyAssigned()` result is false. National Registry metadata, country scoping and detection carry this enum through the existing public contracts. BIC and ISIN continue to admit XK under their scheme-specific rules. XK has no EU VAT routing. Its postal qualification is independent. [Jurisdictions and catalogues](../development/architecture.md#jurisdictions-and-catalogues) · [XK postal evidence](xk.md#xk-postcode-provenance)

**Primary source investigation.**

No holder dataset, identifier
submission, status lookup, issuer contact or personal existence request was used.

1. **Current design framework — SOURCED identity and field separation, exact
   syntax unqualified.** The Ministry of Internal Affairs'
   [Administrative Instruction 09/2023, official Gazette record](https://gzk.rks-gov.net/ActDetail.aspx?ActID=84729)
   was published on 14 December 2023. Its
   [official text/PDF download](https://gzk.rks-gov.net/ActDocumentDetail.aspx?ActID=84729)
   was acquired through the public PDF button: 1,073,807 bytes,
   SHA-256 `ce40454ad67b0754ad9a22fa31c3d955255bf418e4ac5ff5a3fddf12d96c55e0`,
   11 PDF pages including the cover. Article 4(1) explicitly includes
   “Pasaporta e Rregullt”; Article 4(4.5) names
   “Numrin serik të dokumentit të udhëtimit”. The provision separately lists
   document type, document code, state code, personal number and MRZ.
   It gives no serial width, complete ASCII alphabet, mandatory leading letter,
   allocation ranges, significant-zero exclusions or national checksum.

Article 10 provides for a competent commission to determine design and
   protective data, with approval by the Civil Registration Agency's General
   Director. That is evidence of a design-approval mechanism, not acquisition of
   the resulting exhaustive numbering specification. Article 11 preserves
   previously issued documents until expiry and allows remaining stock to be
   issued after entry into force. Article 13 takes effect on Gazette publication;
   signature, publication and first actual issue are distinct dates. The 2024
   model is therefore not silently substituted for all historical documents.

2. **Historical electronic passport framework — SOURCED identity/field only.**
   [MIA 18/2015, Article 7](https://gzk.rks-gov.net/ActDocumentDetail.aspx?ActID=11066)
   lists “Number of passport” separately from personal number, card-access
   number and machine-readable data. Its obtained textual description gives no
   exhaustive number composition. The
   [official status record](https://gzk.rks-gov.net/ActDetail.aspx?ActID=11066&langid=1)
   records publication on 18 September 2015 and repeal by 09/2023. It is a
   historical source for its period, not a current numbering rule. That record
   also links the predecessor
   [18/2011, published 27 October 2011](https://gzk.rks-gov.net/ActDetail.aspx?ActID=8069),
   marked repealed by 18/2015. The predecessor's status was read; its complete
   operative text was not obtained and supplies no inferred rule here.

**PRADO generation boundaries.**

The Council's
[ordinary-passport catalogue](https://www.consilium.europa.eu/prado/en/prado-documents/xkx/A/O/docs-per-type.html)
uses XKX for practical reasons and expressly says it is not an official ISO
country code. That catalogue code is neither `Iso::XK` nor the serial number.
The obtained individual text entries distinguish these ordinary models:

| PRADO ordinary document | Recorded first issue | Qualification limit |
| --- | --- | --- |
| [XKX-AO-01001](https://www.consilium.europa.eu/prado/en/XKX-AO-01001/index.html) | 30 July 2008 | Ordinary non-biometric model; no exhaustive national serial syntax obtained. |
| [XKX-AO-02001](https://www.consilium.europa.eu/prado/en/XKX-AO-02001/index.html) | 31 October 2011 | Separate ordinary biometric model; numbering feature alone does not define the full alphabet/width/allocation. |
| [XKX-AO-03002](https://www.consilium.europa.eu/prado/en/XKX-AO-03002/index.html) | 14 June 2013 | PRADO also states that the exact first-issue date is unknown and the date is derived from issuing. No exact retirement/allocation boundary is inferred. |
| [XKX-AO-04001](https://www.consilium.europa.eu/prado/en/XKX-AO-04001/index.html) | 15 March 2024 | Ordinary model associated with the current period; no exhaustive serial syntax obtained. |

These are official independent document descriptions, not issuer numbering
specifications. Their textual entries were read through web access; direct raw
HTTP acquisition returned 403 for all four. No unseen image text is claimed.
The 2024 external reference N16520 and 2013 external reference
ISU-RKS-PR/A-0003/001 identify reference records, not passport holders' numbers.
Document-version digits 01001/02001/03002/04001 are not passport numbers either.
Separate diplomatic/official entries and UNMIK travel documents do not qualify
ordinary Kosovo passport construction. MRZ `RKS` context and MRZ check digits
are not transferred into a national syntax or checksum.

**Historical series and residual scope.**

**CORROBORATED.** ID06 reproduces the printed ordinary passport biodata pages designated RKS-AO-02001 and RKS-AO-03001 in its own catalogue. The December 2011 and March 2013 specimens visibly label “Passport No.” and show P followed by eight digits. Both distinguish personal number and MRZ check character. ID06’s 03001 designation is distinct from PRADO’s 03002 reference above. Danske independently names its field “Kosovo Passport Number” and supplies the receiving mask `X99999999`. Here X denotes a variable letter position. The fixed P in the PHP subset comes from the ordinary specimens. The eight 9 positions independently establish the decimal suffix. No evidence here qualifies every possible initial. [ID06 v10.2, p. 63](https://www.id06.se/wp-content/uploads/2022/06/Referenslista-av-Pass-och-Nationella-ID-som-kan-skannas-for-ID06-2.0-kort-ver.10.2.pdf#page=63) · [Danske, p. 6](https://danskebank.fi/-/media/pdf/danske-bank/fi/en/national-identifier-list-final.pdf#page=6)

The 2008 non-biometric and March 2024 biometric generations retain open serial boundaries. The Central Election Commission’s 2009 training-manual lead for an earlier K series could not be verified from a readable original during this review. Reopen that case when its document class and printed serial can be inspected, or the 2024 case on a generation-specific specification or corroborated field. Diplomatic, official and UNMIK documents have separate issuing scope. [CEC 2009 training-manual lead](https://kqz-ks.org/wp-content/uploads/2018/06/Doracaku-i-trajnimit-2009_en.pdf)

Neither JavaScript pin nor either Python tree contains a national Kosovo passport module or class-specific tests. No national checksum, exhaustive series allocation, live issuance check or nonassignment guarantee qualified. The strict bounded alphabet can exclude other genuine books and generated values can be unissued. [Normalization, checksum and Python comparison](../development/research.md#comparing-implementations)

<a id="xk-postcode-provenance"></a>

## Kosovo postcode

`xk.postcode` · `Stdnum\XK\Postcode`

`xk.postcode` identifies the postcode of the Kosovo Post addressing system. The UPU's General Addressing Issues table names the jurisdiction and gives its complete lexical format as “Kosovo (UNMIK) | 99999 | N” (printed p. 10). Its length table also gives five positions. Kosovo Post names the field “Postcode” for each office and publishes `10010` for Prishtinë 01, `20010` for Prizren 1, `50010` for Gjakovë 1 and `70050` for Ferizaj 5. All 159 labelled office entries in the retained directory have five digits. The office examples independently witness use. [UPU addressing tables](https://www.upu.int/getmedia/d3a74ae8-f1f2-4c1a-ac1d-e2ef7e992159/General-Addressing-Issues) · [Kosovo Post office directory](https://postakosoves.com/en/orari-dhe-kodet-postare/orari/)

**SOURCED, FORMAT_ONLY.** Accept five contiguous ASCII digits and preserve them as text, including leading zeros. Other widths, prefixes, whitespace and punctuation fall outside the published representation. A syntactically valid code can be unassigned. Checking the first digit, region, final digit, office membership, service, address or delivery would require additional evidence. The directory provides no complete historical allocation or alternative-service boundary. Syntax contributes no independent detection corroboration. The national selector uses the user-assigned jurisdiction approved in [Jurisdictions and catalogues](../development/architecture.md#jurisdictions-and-catalogues).

**Generation.** The native Faker samples the four published office examples above, in that order, using one local draw. The clock has no effect. It supplies a bounded example of the routing field with no guarantee about an office's current service, the destination address, delivery or nonassignment. [Kosovo Post](https://postakosoves.com/en/orari-dhe-kodet-postare/orari/)
