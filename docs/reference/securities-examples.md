# Securities, markets and legal entities

Choose an instrument, market, classification or entity field explicitly. Local checks do not look up an issuer, listing or market status.

[International Securities Identification Number](#international-securities-identification-number) · [CUSIP](#cusip) · [FIGI](#figi) · [SEDOL](#sedol) · [WKN](#wkn) · [CFI](#cfi) · [MIC](#mic) · [Legal Entity Identifier](#legal-entity-identifier)

## International Securities Identification Number

`global.isin` checks two prefix letters, a nine-character alphanumeric national securities identifying number (NSIN) and one decimal control. It uppercases ASCII and trims outer ASCII whitespace. The prefix identifies a numbering context and does not always identify the issuer's country.

```php
use Stdnum\Global\Isin;
use Stdnum\Global\IsinFormat;

// Independently constructed structural example; no assignment claim.
$isin = Isin::parse('DE0001234565');
$isin->format(IsinFormat::Masked); // D**********5
$test = Isin::fake(country: 'DE', seed: 42); // DE0006011034
```

ISIN expands each letter to 10–35 and applies MOD 10 Double-Add-Double to the resulting digits. An NSIN that meets this international check may still fail its national CUSIP, SEDOL or WKN rules. [ISIN rules and prefix scope](banking-and-securities.md#global-isin-provenance)

## CUSIP

`global.cusip` checks six issuer positions, two issue positions and one decimal control. Input uses uppercase ASCII and preserves historical all-numeric codes. The private-placement symbols `*`, `@` and `#` are permitted only at positions 6–8.

```php
use Stdnum\Global\Cusip;
use Stdnum\Global\CusipFormat;

// CGS's public arithmetic illustration, without an allocation/status claim.
$number = Cusip::parse('392690QT3');
$number->getIssuerIdentifier();       // '392690'
$number->getIssueIdentifier();        // 'QT'
$number->getBody();                   // '392690QT'
$number->getCheckDigit();             // '3'
$number->format(CusipFormat::Masked); // '*********'
$synthetic = Cusip::fake(seed: 42);
```

CUSIP maps letters to 10–35 and the three symbols to 36–38. It alternates weights 1 and 2 over the eight character values, then sums the decimal digits of each product. With the control added, the sum must be divisible by 10. ISIN expands letters before weighting and therefore uses a different calculation. [CUSIP structure and arithmetic](banking-and-securities.md#global-cusip-provenance)

## FIGI

`global.figi` checks the twelve-character Financial Instrument Global Identifier. It accepts the normative upper-case ASCII syntax, including both BB and KK provider prefixes.

```php
use Stdnum\Global\Figi;
use Stdnum\Global\FigiFormat;

// OpenFIGI's published arithmetic example.
$number = Figi::parse('BBG000BLNQ16');
$number->getProviderPrefix();       // 'BB'
$number->getBody();                 // '000BLNQ1'
$number->getCheckDigit();           // '6'
$number->format(FigiFormat::Masked); // '************'
$synthetic = Figi::fake(seed: 42);
```

The native generator fixes the BBG profile, draws eight characters and computes the FIGI control. A matching identifier supplies no evidence of provider certification, asset identity or listing. [FIGI scope and controls](banking-and-securities.md#global-figi-provenance)

## SEDOL

`global.sedol` accepts a six-character body and one decimal control. Modern bodies start with a consonant from B to Z. The remaining five positions may also contain digits. Historical all-numeric codes preserve leading zeros.

```php
use Stdnum\Global\Sedol;
use Stdnum\Global\SedolFormat;

// LSEG's published arithmetic example, without an assignment/status claim.
$number = Sedol::parse('B1F3M59');
$number->getBody();                 // 'B1F3M5'
$number->getCheckDigit();           // '9'
$number->format(SedolFormat::Masked); // '*******'
$synthetic = Sedol::fake(seed: 42);
```

LSEG uses weights 1, 3, 1, 7, 3, 9. The example's body sums to 161 and its control of 9 completes a multiple of ten. A divisible body takes control 0. LSEG's negative example `B1H54P6` requires control 7. [SEDOL editions and worked examples](banking-and-securities.md#global-sedol-provenance)

## WKN

`de.wkn` checks the six-character German Wertpapierkennnummer. It accepts historical numeric and modern uppercase alphanumeric forms, excluding I and O. WKN has no checksum.

```php
use Stdnum\DE\Wkn;
use Stdnum\DE\WknFormat;

$number = Wkn::parse('PAG911');
$number->value();                  // 'PAG911'
$number->compact();                // 'PAG911'
$number->format(WknFormat::Masked); // '******'
Wkn::check('PAG91');                // GenericInvalidReason::InvalidLength
Wkn::fake(seed: 42);               // deterministic synthetic digit-led subset
```

All-letter strings can pass the local parser even where WM's allocation patterns require a digit. The generator chooses a digit followed by five allowed characters. The API has neither a directory lookup nor a WKN-to-ISIN converter. [WKN registration and structural limits](de.md#de-wkn-provenance)

## CFI

`global.cfi` checks the six-letter ISO 10962:2021 Classification of Financial Instruments code. The first letter is a category, the second is a group and the four remaining letters are attributes.

```php
use Stdnum\Global\Cfi;
use Stdnum\Global\CfiFormat;

$number = Cfi::parse('esvufr');
$number->compact();                 // 'ESVUFR'
$number->category();                // 'E'
$number->group();                   // 'S'
$number->attributes();              // 'VUFR'
$number->format(CfiFormat::Masked);  // '******'
$synthetic = Cfi::fake(seed: 42);     // 'ESRTFN'
```

The parser checks lexical structure. For example, `XXXXXX` can pass without corresponding to a defined classification in SIX's maintained list. X and M have context-dependent meanings in the classification. The native generator constructs 72 combinations in the ES ordinary-share subset. [CFI syntax and generation scope](banking-and-securities.md#global-cfi-provenance)

## MIC

`global.mic` checks four ASCII letters or digits under ISO 10383. It uppercases letters, trims outer ASCII whitespace and preserves zeros. There is no checksum.

```php
use Stdnum\Global\Mic;
use Stdnum\Global\MicFormat;

// A fictional example published in the Registration Authority FAQ.
$number = Mic::parse(' abcd ');
$number->code();                    // 'ABCD'
$number->compact();                 // 'ABCD'
$number->format(MicFormat::Masked); // '****'
$synthetic = Mic::fake(seed: 42);    // lexical sample 'LGUO'
```

Operating and segment MICs have the same syntax. Their relationships, effective dates and status require the registration authority's list. The library performs no live lookup and excludes the changing list from the package. [MIC rules and authority register](banking-and-securities.md#global-mic-provenance)

## Legal Entity Identifier

`global.lei` checks 18 alphanumeric positions followed by two decimal controls. Expanded letters and digits are evaluated in their original order modulo 97, with required remainder 1. ASCII lowercase and outer ASCII whitespace normalize. Leading zeros survive.

```php
use Stdnum\Global\Lei;
use Stdnum\Global\LeiFormat;

// Independently constructed structural example; no assignment claim.
$lei = Lei::parse('00000000000000000098');
$lei->format(LeiFormat::Masked); // 0******************8
$test = Lei::fake(seed: 42);
```

Modern assignments use an initial-issuer prefix, reserved `00`, twelve entity-specific characters and controls `02`–`98`. Historically issued LEIs may differ in positions 5–6. Modulo-valid `00`, `01` or `99` controls are accepted under the documented historical compatibility policy without an issue-date lookup. The prefix cannot establish the current managing local operating unit after a transfer. The registry's company facet also includes eligible funds, trusts and individuals acting in business. [LEI editions and historical bounds](banking-and-securities.md#global-lei-provenance)
