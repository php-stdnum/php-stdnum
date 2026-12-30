# php-stdnum

Validate, normalize and format identifiers in PHP before you import a file, accept a form submission or store a value. php-stdnum covers **606 identifier types**, including VAT and tax numbers, company and personal identifiers, IBANs, payment cards, passports, ISBNs and postal codes.

The core provides **typed validation failures** and works offline with no third-party runtime dependencies. Detect possible types, generate synthetic fixtures for **594 types**, extract encoded fields from **189 types** and display validation errors in **76 locales**. Laravel, Symfony, Doctrine and FakerPHP integrations are optional.

[Documentation website](https://php-stdnum.org/) · [Search the identifier catalogue](https://php-stdnum.org/identifiers.html) · [Browse the inventory](https://github.com/php-stdnum/php-stdnum/blob/main/IDENTIFIERS.md)

[Guides and examples](https://github.com/php-stdnum/php-stdnum/blob/main/docs/README.md#guides) · [Birth dates and age checks](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/api.md#comparing-personal-fields) · [Related identifiers](#work-with-related-identifiers) · [Localization](#localized-validation-messages) · [Optional integrations](#optional-integrations) · [VIES migration](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/online-verification.md)

## Installation

Requires 64-bit PHP `^8.3` with the ctype and json extensions. Tested on PHP 8.3–8.6.

Install the offline library with Composer.

```sh
composer require "php-stdnum/php-stdnum:^0.6"
```

**Using VIES in v0.5.1?** [Migrate your verifier](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/online-verification.md#check-a-registration) while v0.5.1 is still installed. If you use the dedicated Laravel or Symfony CNP rules, [move to the shared rules](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/cnp-migration.md). Composer keeps `^0.5` below 0.6.0. [Upgrade notes](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/compatibility.md#upgrading-from-v051)

For a new application that also checks registrations through [php-stdnum/online](https://github.com/php-stdnum/online), declare both dependencies together.

```sh
composer require "php-stdnum/php-stdnum:^0.6" "php-stdnum/online:^0.1"
```

[Upgrading from v0.3.0](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/compatibility.md#upgrading-from-v030) covers stored values and Symfony validator caches. Moving from `^0.2` also requires a constraint change. [Review message and fallback changes](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/compatibility.md#upgrading-validation-messages-from-v021) before updating snapshots or custom templates.

## Quick start

Save this as `example.php` beside your application's `composer.json` and run `php example.php`. This ISBN-10 is a worked example from RFC 3187.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Isbn10;

$book = Isbn10::parse('0-395-36341-1');
echo $book->compact(), PHP_EOL;             // 0395363411
echo $book->toIsbn13()->compact(), PHP_EOL; // 9780395363416

$reason = Isbn10::check('0-395-36341-2');
var_dump($reason === GenericInvalidReason::InvalidChecksum); // bool(true)
```

Use the PHP class for the field you expect. The inventory pairs each class with its local name, purpose and selector, such as `global.isbn10` for integrations. [Shared API](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/api.md) · [ISBN conversions](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/publication-examples.md#international-standard-book-numbers)

| When you need | Call | Result |
| --- | --- | --- |
| A yes/no answer | `Isbn10::isValid($input)` | Boolean |
| The validated value | `Isbn10::parse($input)` | Immutable object, or an exception with a typed `$reason` |
| A value only on success | `Isbn10::tryParse($input)` | Object or `null` |
| The first failed check | `Isbn10::check($input)` | A typed reason, or `null` on success |
| Canonical text or a display form | `$book->compact()`, `$book->format($format)`, `$book->mask()` | String, preserving significant zeros |

[Normalize and mask a value](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/serialization.md#choose-a-representation) · [Import a CSV](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/usage.md#import-identifiers-from-a-csv) · [Handle typed errors](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/usage.md#handle-invalid-input)

Save each of the following examples in a separate file beside `composer.json`.

## Read encoded fields

Use [semantic extraction](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/api.md#discover-encoded-components) to read bank, company, personal or document fields. Keep leading zeros when joining on a code. For example, this synthetic Czech bank account carries a four-digit payment system code.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\CZ\BankAccount;

$account = BankAccount::parse('27/0071');
echo $account->paymentSystemCode(), PHP_EOL; // 0071
```

For [30 personal identifier types](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/api.md#comparing-personal-fields), you can compare a date, age or sex marker after structural validation. This synthetic Polish PESEL encodes a complete birth date. The example uses a fixed day so that the result is reproducible.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\Localization\ValidationMessages;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\Semantic\CivilAge;
use Stdnum\Semantic\PersonalRequirements;
use Stdnum\Semantic\RequirementFailure;

$day = new \DateTimeImmutable('2026-03-01 UTC');
$code = Pesel::fake(birthDate: new \DateTimeImmutable('2006-03-02 UTC'), seed: 42, now: $day);
echo $code->encodedBirthDate()->format('Y-m-d'), PHP_EOL; // 2006-03-02
echo CivilAge::years($code, $day), PHP_EOL;              // 19

$policy = new PersonalRequirements(at: $day, minAge: 20);
$failure = $policy->failure($code);
if ($failure !== null) {
    echo (new ValidationMessages('ro'))->message($failure->value), PHP_EOL;
    // Identificatorul nu îndeplinește cerința.
}

// The Italian code leaves the century uncertain.
$italian = CodiceFiscale::fake(seed: 42, now: $day);
var_dump($policy->failure($italian) === RequirementFailure::Unavailable); // bool(true)
```

A comparison returns `null` on success, `Mismatch` for a known difference and `Unavailable` for insufficient evidence. [Personal requirements](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/api.md#comparing-personal-fields) also support a birth date, an upper age limit and encoded sex. A field describes how the identifier was formed. It cannot establish a person’s identity, gender or legal eligibility. [Handling ambiguous dates](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/usage.md#handle-uncertain-readings)

## Work with related identifiers

Use the [relationships catalogue](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/relationships.md) to find typed conversions and their limits. For example, extract a company number from a French establishment. To reconstruct that establishment, keep its five-digit NIC.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\FR\Siret;

$site = new Siret('001 234 566 00014');
$company = $site->toSiren();
echo $company->value(), PHP_EOL; // 001234566
var_dump($company->toSiret($site->nic)->value() === $site->value()); // bool(true)
```

Conversions run offline when you call them. [Check the return type](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/relationships.md#read-the-return-type) before using a result. Some methods can return `null` or several candidates. A structural match cannot confirm registration or common ownership.

## Detect possible types

If an import mixes several identifier types, supply the scope you expect. Here the field contains an international publication identifier.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\Detection\Scope;
use Stdnum\Stdnum;

$matches = Stdnum::detect('0-395-36341-1', Scope::global());
echo $matches->best()?->id, PHP_EOL; // Stdnum\Global\Isbn10
```

`all()` lists the candidates, ranked by the checks each passed. `best()` returns `null` for no match, a tie for first place, or an all-types scan spanning multiple jurisdictions. [Choosing a scope](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/usage.md#detect-possible-types)

## Generate test data

Within a package version, a fixed seed and the same options reproduce the same native value. For date-dependent types, also supply a fixed `now`.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\Global\Isbn10;

echo Isbn10::fake(seed: 42)->compact(), PHP_EOL; // 064861526X
```

For FakerPHP, install `composer require --dev fakerphp/faker` and register php-stdnum’s provider on each generator in your test setup or development factory. Keep that setup out of application boot code that also runs without development packages. The formatter returns the same native object type.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Faker\Factory;
use Stdnum\FakerPHP\IdentifierProvider;

$faker = Factory::create();
$faker->addProvider(new IdentifierProvider());
echo $faker->stdnumIdentifier('global.isbn10', seed: 42)->compact(), PHP_EOL; // 064861526X
```

Generated values can repeat or coincide with real identifiers. Each type documents whether its generator constructs a pattern, satisfies a control calculation or draws from published specimens. [Native generation](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/generation.md) · [FakerPHP](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/fakerphp.md)

## Localized validation messages

Choose from **76 locales across 73 primary language codes**. Each catalogue has 33 source messages in v0.6.0. If your application reads Laravel’s former `cnp_` keys directly, [migrate those lookups](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/cnp-migration.md#move-the-messages). [See the complete language and locale list](https://github.com/php-stdnum/php-stdnum/blob/main/docs/development/translations.md#bundled-locales), including both Portuguese regions, Chinese in Simplified and Traditional scripts, and Serbian in Cyrillic and Latin scripts.

**Speak another language?** [Join the translation review](https://github.com/php-stdnum/php-stdnum/issues/16). A suggestion for a single message is welcome.

<details>
<summary>All supported languages and locale codes</summary>

- **A–B** Albanian `sq`, Amharic `am`, Arabic `ar`, Armenian `hy`, Azerbaijani `az`, Belarusian `be`, Bengali `bn`, Bosnian `bs`, Bulgarian `bg`, Burmese `my`.
- **C–D** Catalan `ca`, Chinese (Simplified) `zh_CN`, Chinese (Traditional) `zh_TW`, Croatian `hr`, Czech `cs`, Danish `da`, Dhivehi `dv`, Dutch `nl`, Dzongkha `dz`.
- **E–G** English `en`, Estonian `et`, Faroese `fo`, Filipino `fil`, Finnish `fi`, French `fr`, Georgian `ka`, German `de`, Greek `el`.
- **H–J** Haitian Creole `ht`, Hebrew `he`, Hindi `hi`, Hungarian `hu`, Icelandic `is`, Indonesian `id`, Irish `ga`, Italian `it`, Japanese `ja`.
- **K–L** Kazakh `kk`, Khmer `km`, Korean `ko`, Kyrgyz `ky`, Lao `lo`, Latvian `lv`, Lithuanian `lt`, Luxembourgish `lb`.
- **M–P** Macedonian `mk`, Malay `ms`, Maltese `mt`, Mongolian `mn`, Nepali `ne`, Norwegian Bokmål `nb`, Norwegian Nynorsk `nn`, Pashto `ps`, Persian `fa`, Polish `pl`, Portuguese (Brazil) `pt_BR`, Portuguese (Portugal) `pt`.
- **R–S** Romanian `ro`, Russian `ru`, Serbian (Cyrillic) `sr`, Serbian (Latin) `sr_Latn`, Sinhala `si`, Slovak `sk`, Slovenian `sl`, Spanish `es`, Swahili `sw`, Swedish `sv`.
- **T–Z** Tajik `tg`, Tamil `ta`, Thai `th`, Turkish `tr`, Turkmen `tk`, Ukrainian `uk`, Urdu `ur`, Uzbek `uz`, Vietnamese `vi`.

</details>

In [plain PHP](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/localization.md), pass a typed reason to `ValidationMessages`. Locale lookup accounts for compatible scripts and regions and falls back to English. For Chinese, specify a script or region such as `zh_CN` or `zh_TW`.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\Global\Isbn10;
use Stdnum\Localization\ValidationMessages;

$reason = Isbn10::check('0-395-36341-2');
if ($reason !== null) {
    echo (new ValidationMessages('ro'))->message($reason), PHP_EOL;
    // Suma de control a identificatorului este incorectă.
}
```

In Laravel, select a bundled application locale and configure the translator’s fallback. In Symfony, enable translation and load the `validators` domain. Both frameworks use their own locale rules.

English (`en`) and Romanian (`ro`) are the reference languages. The maintainer reviewed all 52 messages in each catalogue for v0.4.0. All 76 catalogues remained unchanged through v0.5.1.

The community reviewed [Arabic (`ar`)](https://github.com/php-stdnum/php-stdnum/pull/30), [Thai (`th`)](https://github.com/php-stdnum/php-stdnum/issues/16#issuecomment-8036842924) and [Uzbek (`uz`)](https://github.com/php-stdnum/php-stdnum/pull/28) for v0.5.1. We merged the corrections after that release. Version 0.6.0 includes all 32 corrections to messages still in use.

The Persian (`fa`) catalogue has since received a complete review of all 33 messages, and the Kyrgyz (`ky`) catalogue has received a partial review. Six locales are fully reviewed, one is partially reviewed and 69 remain open for review.

Outside English and Romanian, the original 50 messages were AI-drafted and independently AI-reviewed. The two comparison messages added in v0.4.0 received AI review in all 76 locales. [Translation guide](https://github.com/php-stdnum/php-stdnum/blob/main/docs/development/translations.md#review-and-corrections)

<a id="framework-integrations"></a>

## Optional integrations

| Setup and examples | When to use it |
| --- | --- |
| [Laravel](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/laravel.md) | Check [IBAN and EU VAT numbers](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/laravel.md#validate-an-iban-and-an-eu-vat-number) or [Romanian CNP and CUI/CIF fields](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/laravel.md#form-requests-and-rules), cast Eloquent attributes and mask HTTP resources. |
| [Symfony](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/symfony.md) | [Validate a French SIRET and SIREN](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/symfony.md#validate-a-french-siret-and-compare-its-siren) with Symfony Validator, build editable Form fields and configure Serializer output. |
| [Doctrine](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/doctrine.md) | Persist canonical text using DBAL types, ORM mappings and optional DoctrineBundle configuration. |
| [FakerPHP](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/fakerphp.md#install-and-register) | Register the provider on each Faker generator. Generate typed fixtures such as [synthetic tax numbers for several countries](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/fakerphp.md#generate-reproducible-tax-numbers-for-several-countries) in tests and factories. |

## Validation and privacy

Tests use authoritative specifications and published examples where available. For some types, they also check issued organization identifiers from official registers.

A successful offline parse confirms the documented structure. Issuance, ownership, authenticity and current registration require separate evidence. For lookups in public services, install the separate [php-stdnum/online](https://github.com/php-stdnum/online) package. It has clients for VIES, ANAF, Companies House, Crossref, ROR and others. A request leaves your application only when your code calls a client. Submit only values you are authorized to share. [What validation establishes](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/limitations.md) · [Online verification](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/online-verification.md)

Registered identifiers expose their canonical text through string conversion, JSON and the standard framework adapters. Use `$identifier->mask()` for display. An [explicit pattern](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/serialization.md#choose-visible-positions) can reveal more than the default. The mask of a national personal number, such as a CNP, hides every character. [What a mask shows](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/serialization.md#what-a-mask-shows). Applications control access, storage and disclosure. [Serialization and disclosure](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/serialization.md)

## Community contributions

Thank you to everyone who improves php-stdnum through code, documentation, identifier research and translations.

- [@johnprox](https://github.com/johnprox) reviewed all 52 Uzbek messages and refined 19 of them in [PR #28](https://github.com/php-stdnum/php-stdnum/pull/28).
- [@ffe111](https://github.com/ffe111) suggested more natural Thai wording in the [translation review](https://github.com/php-stdnum/php-stdnum/issues/16#issuecomment-8036842924).
- [@mahmoodmohamad](https://github.com/mahmoodmohamad) reviewed the Arabic catalogue and improved 13 messages, including those about age limits, in [PR #30](https://github.com/php-stdnum/php-stdnum/pull/30).
- [@Sukun088](https://github.com/Sukun088) suggested clearer wording for two Kyrgyz age requirements, incorporated in [PR #48](https://github.com/php-stdnum/php-stdnum/pull/48).
- [@kiajahan](https://github.com/kiajahan), a native Persian speaker, [reviewed all 33 Persian messages](https://github.com/php-stdnum/php-stdnum/issues/16#issuecomment-8219245997) and suggested six wording improvements.

[GitHub contributors](https://github.com/php-stdnum/php-stdnum/graphs/contributors) · [Review a translation](https://github.com/php-stdnum/php-stdnum/issues/16) · [Contribution guide](https://github.com/php-stdnum/php-stdnum/blob/main/CONTRIBUTING.md)

## Documentation and project policies

For general questions, contact [contact@php-stdnum.org](mailto:contact@php-stdnum.org). [Report a validation problem](https://github.com/php-stdnum/php-stdnum/issues/new/choose) with a synthetic example. Keep personal identifiers out of reports.

- [Documentation contents](https://github.com/php-stdnum/php-stdnum/blob/main/docs/README.md) · [Installation and compatibility](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/compatibility.md)
- [Identifier rules and sources](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/README.md) · [API reference](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/api.md) · [Rules with incomplete evidence](https://github.com/php-stdnum/php-stdnum/blob/main/PROVENANCE.md)
- [Contributing](https://github.com/php-stdnum/php-stdnum/blob/main/CONTRIBUTING.md) · [Security reporting](https://github.com/php-stdnum/php-stdnum/blob/main/SECURITY.md) · [MIT license](https://github.com/php-stdnum/php-stdnum/blob/main/LICENSE) · [Third-party notices](https://github.com/php-stdnum/php-stdnum/blob/main/NOTICE.md)

Project-owned code is licensed under MIT. Bundled third-party data retain their source-specific terms and attribution. [Notices](https://github.com/php-stdnum/php-stdnum/blob/main/NOTICE.md) · [File-level licenses](https://github.com/php-stdnum/php-stdnum/blob/main/REUSE.toml)
