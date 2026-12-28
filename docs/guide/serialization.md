# Presentation and serialization

Registered identifiers provide canonical text for string conversion, JSON and the framework-neutral presenter. Select the scheme’s mask before you show a value to someone who may not see all of it.

General-purpose getter discovery can expose derived information, including birth dates. A scalar JSON contract only governs encoders that honor it. For Symfony DTOs, [select the identifier normalizer ahead of object traversal](../integrations/symfony.md#serializer). In custom resources, return only the fields your application intends to disclose.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\Integration\IdentifierPresenter;
use Stdnum\RO\Vat;
use Stdnum\RO\VatFormat;

$presenter = new IdentifierPresenter();
$vat = Vat::parse('11111110');

echo $presenter->present($vat), PHP_EOL; // 11111110
echo $presenter->present($vat, 'masked'), PHP_EOL; // ********
// RO 11111110
echo $presenter->present($vat, VatFormat::Separated), PHP_EOL;
// 11111110
echo $presenter->fromString('ro.vat', 'RO 111 111 10'), PHP_EOL;
var_dump($presenter->nullable(null)); // NULL
```

## Choose a representation

| Surface | Output |
| --- | --- |
| Native `value()`, `compact()`, raw format, string and JSON | Full identifier text under the selected scheme’s normalization rules |
| Native `format(TypeFormat::…)` | Selected native presentation, including [masks](#what-a-mask-shows) and scheme-specific grouping where supplied |
| Presenter, Laravel HTTP Resource and opt-in Symfony normalizer | Canonical by default. Select `masked` or an available native format. Laravel Resources also include the selector. |
| Symfony Forms | Canonical text by default, with an editable native format where supported |
| Eloquent and Doctrine | Typed nonnull reads and canonical text writes. Null passes through. |
| Native PHP serialization | Round-trips registered objects and validates the identifier again when restoring it. The serialized data contains the identifier. |

The presenter accepts the exact native enum or its lowercase case name, such as `raw` or `separated`. The string `canonical` selects `compact()`. Unknown representations, a foreign enum or unsupported options are configuration errors. Canonical, raw and separated representations can reveal the complete identifier.

Each type defines its own `separated` form. For national VAT numbers this can be `SK1122334455`, `RO 11111110` or `135 792 460` without the country. When a list must look uniform, pass each national object to `Stdnum\EU\Vat::fromNational()`, or parse the text with its country prefix. The separated form of the result is always the prefix, a space and the number, for example `DE 135792460`.

Selecting `masked` uses the type’s native mask. A type without a mask, such as EU VAT, gets one asterisk per canonical byte. A failing native mask raises an error. Keep masked output out of storage and editing paths that need the original value.

### Choose visible positions

Use `mask()` or `mask(null)` for the [default policy](#what-a-mask-shows). A custom pattern replaces that policy for one display. It can expose details the default hides, including parts of an embedded personal number. Review the audience and purpose before choosing visible positions. These synthetic examples illustrate the syntax.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\Global\Iban;
use Stdnum\Global\PaymentCardPan;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\RO\Cnp\Cnp;

$cnp = Cnp::parse('2700925426704');
echo $cnp->mask(), PHP_EOL; // *************
echo $cnp->mask('**********###'), PHP_EOL; // **********704
echo $cnp->mask('***********##'), PHP_EOL; // ***********04

$iban = Iban::parse('RO85 TEST 0000 0000 0000 1234');
echo $iban->mask(), PHP_EOL; // RO******************1234
echo $iban->mask(pattern: '##********************##'), PHP_EOL; // RO********************34

$pan = PaymentCardPan::parse('0000000000000000');
echo $pan->mask(), PHP_EOL; // ************0000
echo (new IdentifierPresenter())->mask($pan, '**************##'), PHP_EOL; // **************00
```

Each `*` hides one position and each `#` copies one position from `compact()`. Use exactly one symbol per Unicode code point, including punctuation in the canonical value. Input separators discarded by the parser do not count. A combining mark counts separately from its base letter. For example, `8/Ă` has three positions. The pattern `***###` always needs six positions. It cannot consume a variable prefix.

An empty pattern, a length mismatch, any other symbol or a result identical to the canonical text throws `InvalidArgumentException`. Hiding only literal asterisks would expose the whole value. A pattern of all asterisks hides every position.

The pattern stays local to the call. It does not configure diagnostics, framework defaults, JSON, serialization or storage. Pass a pattern to `IdentifierPresenter::mask()` explicitly. The representation argument of `present()`, `nullable()` and `fromString()` still selects a named format.

### What a mask shows

A mask is for a screen, a receipt or a support message. It hides characters in one text. The object, its canonical text and every stored copy still hold the full number.

| Identifier | What stays visible |
| --- | --- |
| Every type with the `person` kind in the registry, such as a CNP, a PESEL, a US social security number or a Spanish VAT number | Nothing |
| IBAN | The country and the last four characters, as in `DE****************5140`. Only the country for Brazil, Iceland, Mauritius and Seychelles, for a Nordea personal account in Sweden and for a Polish individual tax account or social insurance account. |
| Payment card number | The last four digits |
| Some other business and VAT numbers, such as a German VAT number or a French SIREN | A few characters, for example the last two. Even a short suffix can link records. The Dutch VAT subnumber alone does not establish whether the holder is a sole trader. |
| Some public codes, such as an ISBN, an ISIN or an ORCID iD | The first and the last character |
| Every other type | Nothing |

**Why a personal number is hidden completely.** Its digits have a meaning. A first digit can state a sex and a century, and a serial can state a sex or a region. A few visible digits can also be enough to rebuild the rest. With the sex, the birth date and the county, the last three digits of a CNP leave only a few possible numbers. The Swedish VAT number of a sole trader contains the personal number, and a British UTR belongs to a person or a company. Both are hidden too, although the registry lists them under other kinds.

**Why some accounts show no digits.** The last characters of an Icelandic IBAN belong to the identity number of the holder. A [Nordea personal account](https://www.nordea.se/privat/produkter/konton-betalningar/clearingnummer.html) in Sweden can have the personal number of the holder as its account number, and a [Polish individual tax account](https://podatki.gov.pl/pytania-i-odpowiedzi/mikrorachunek/z-czego-sklada-sie-mikrorachunek-podatkowy) contains a PESEL or a NIP. A [Polish social insurance account](https://www.zus.pl/documents/10182/167561/Jak_wypelnic_dokument_platniczy_ulotka.pdf) can end with the NIP of the payer. In [Brazil](https://www.bcb.gov.br/Pom/Spb/Ing/IBAN-Guidelines_English.pdf) the last characters state the type of account and the position of the holder in a joint account, in Mauritius and Seychelles the currency. The linked documents describe the accounts in Sweden, Poland and Brazil. The one for Brazil is from 2013. For Iceland, Mauritius and Seychelles this list follows the examples in the [SWIFT IBAN registry](https://www.swift.com/standards/standards-resources), which does not name these fields. A bank can put other facts into its account numbers.

**When people must recognise their own number.** Use the type’s mask for an IBAN or payment card. Taking the last four characters yourself would bypass the account exceptions above. For personal numbers, consider a label chosen by the user or the date the record was added.

- **Length can reveal information.** Most native masks replace each hidden byte with one asterisk. A DOI can therefore show more asterisks than Unicode characters. The Mexican RFC counts Ñ as one character. A Czech birth number with nine digits was issued to someone born before 1954.
- **Two numbers can have the same mask.** Do not compare, deduplicate or cache by masked text, and do not use it as a key. Review snapshots after an update of the package, because a mask can hide more.
- **Official short forms belong to one document.** Some authorities print a part of a number in a certain letter or publication. The library does not copy these forms. [PCI DSS](https://www.pcisecuritystandards.org/faqs/1492/) limits what a card display may show. The limit is a maximum, not a duty to show digits.
- **A mask is not anonymous data.** It gives no access control and no protection for stored values. The rules that apply to your application still apply.

`fromString($type, $value, representation: 'canonical', options: [], now: null)` uses the selected type’s parser. Invalid input raises `PresentationException` with a safe reason and, when available, the type. This includes the scalar input bound, reported as `input_too_large`. Invalid selectors or parser configuration raise `InvalidArgumentException`. Use `nullable()` to preserve null.

### Restore a known type

The JSON string carries no selector. Keep the expected type in your schema or store a trusted selector separately. Revalidate the decoded string before use. Only restore native PHP data from a trusted source.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\RO\Vat;

$vat = Vat::parse('11111110');
$json = json_encode($vat, JSON_THROW_ON_ERROR);
echo $json, PHP_EOL; // "11111110"

$text = json_decode($json, flags: JSON_THROW_ON_ERROR);
echo Vat::parse($text)->compact(), PHP_EOL; // 11111110

$copy = unserialize(serialize($vat), ['allowed_classes' => [Vat::class]]);
var_dump($copy instanceof Vat && $copy->compact() === $text); // bool(true)
```

## Choose the normalizer deliberately

The semantic methods added in v0.4.0 use explicit names such as `encodedSex()`, `birthDateCandidates()` and `addressCode()`. Ordinary Symfony `ObjectNormalizer` discovery gains no keys from these methods. It can still expose existing getters, public properties, nested dates and enum data. A custom extractor, template, reflection tool or resource that calls every public method can disclose the new readings. Allowlist the response fields and inspect nested objects and collections too.

For DTOs, register `IdentifierNormalizer` before `ObjectNormalizer` and `JsonSerializableNormalizer` to apply the selected representation. With `JsonSerializableNormalizer` first, a registered identifier takes its canonical JSON path and skips the identifier mask. Check the actual service priorities after enabling or disabling the bundle. [Standalone and bundled examples](../integrations/symfony.md#serializer)

Canonical strings may themselves encode personal details. Keep both canonical and masked responses within the authorized audience. Laravel resources should select the intended representation explicitly. Eloquent casts and Doctrine persist the canonical string, so hydrate the object before calling a component method.

## Include public metadata

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\Integration\IdentifierPresenter;
use Stdnum\RO\Vat;

$vat = Vat::parse('11111110');
$presenter = new IdentifierPresenter();
echo json_encode($presenter->metadata($vat)), PHP_EOL; // []
$fields = $presenter->metadata($vat, ['type', 'iso']);
echo json_encode($fields), PHP_EOL; // {"type":"ro.vat","iso":"RO"}
```

Choose from `type`, `iso`, `scheme`, `name`, `localName`, `abbreviation` and `kinds`. A global type has `iso: null` and `scheme: 'global'`. National and EU types have `scheme: null`. A country code identifies a register or region. Branch-specific `kinds` identify applicable purposes. The presenter excludes personal fields such as date of birth, sex or county. Applications must explicitly authorize access to derived data.

## Protect diagnostics and application data

Parsing and native generation return the same value-object type with the same representations. Generated values can coincide with issued identifiers. Treat serialized objects, JSON, detection results containing parsed objects, editable form data and database values as full data. Deserialize PHP objects only from a trusted source.

What a debug dump shows depends on the type:

| Type | `print_r()` and `var_dump()` | `var_export()` and the Symfony or Laravel `dump()` |
| --- | --- | --- |
| Implements `Stdnum\Contract\SensitiveIdentifier` | Hide the number | Hide the number |
| Any other type that lists `Kind::Person` and not `Kind::Vat`, such as `RO\Cnp\Cnp` and `US\Ssn`, and `GB\Utr`, since v0.6.0 | Hide the number | Show the number |
| `Stdnum\Global\Imei`, since v0.5.0, including an object obtained from a MEID | Hide the number | Show the number |
| Every other type | Show the number | Show the number |

The second row leaves out VAT types because businesses print their numbers on invoices.

**A number in the last row can still be personal.** `EU\Eori` and most VAT types belong there. The VAT number of a Swedish sole trader contains the personnummer. A Latvian VAT number can contain the personal code, and a Bulgarian one from before 2024 the ЕГН. [VAT numbers built from personal fields](european-business.md#personal-and-organisation-tax-fields)

Outside the first row, every type has a public `value` property. An array cast and `dd()` therefore show the number too, and so can a failed PHPUnit assertion. For every type, `value()`, string conversion, JSON and native serialization return it in full. Check nested objects and exceptions too. An outer object may retain the input even when the identifier hides it. Keep these representations out of logs, traces and telemetry.

Library-owned diagnostics use protected parameters, value-independent messages and safe framework errors. `SensitiveIdentifier` identifies types whose package exceptions also redact the input property. Existing public exception properties for other types can retain bounded input. Frameworks may retain the submitted value in request objects, form views, violation roots and profiler data. PHP can print named-argument labels in traces, so use fixed argument names and avoid unpacking request keys into them.

Applications decide which fields to collect, who can view them, and how to implement access control, encryption or tokenization, retention, logging and any required secure transport. A typed cast converts a value to or from a database column. Applicable scheme and legal obligations still govern storage and disclosure.

- **Payment card PAN.** PCI distinguishes display masking from protection of stored PAN. Configure the application and its storage system for the applicable requirements. [PCI SSC FAQ 1492](https://www.pcisecuritystandards.org/faqs/1492/)
- **Indian Aadhaar and VID.** The Aadhaar Act restricts offline-verification entities from collecting, using or storing Aadhaar numbers and regulates public display. UIDAI requires an Aadhaar Data Vault for requesting entities that store full numbers. The separate transient VID checker implements the express VID non-storage rule. [Aadhaar Act, §§8A and 29](https://uidai.gov.in/en/aadhaar-act) · [UIDAI circular 14/2025](https://uidai.gov.in/images/Circular-No.14_of-2025.pdf) · [VID scope and regulation](../reference/in.md#in-vid-non-storage)
- **IOSS and US Medicare.** Irish Revenue's guidance asks that IOSS numbers be kept confidential and provided securely when a transport company forwards one to customs. CMS calls the MBI confidential and uses it in Medicare transactions. Authorize the recipient and protect the data at the application boundary. [IOSS references](../reference/eu.md#eu-oss-provenance) · [CMS MBI guidance](https://www.cms.gov/training-education/partner-outreach-resources/new-medicare-card/medical-beneficiary-identifiers-mbis)

See the integration guides for null handling, errors, storage and framework-specific options. [Laravel](../integrations/laravel.md) · [Symfony](../integrations/symfony.md) · [Doctrine](../integrations/doctrine.md)
