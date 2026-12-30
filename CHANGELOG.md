# Changelog

Changes follow [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Examples show how to [check IBAN and EU VAT fields in Laravel](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/laravel.md#validate-an-iban-and-an-eu-vat-number), [compare a SIRET and SIREN in Symfony](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/symfony.md#validate-a-french-siret-and-compare-its-siren) and [generate VAT fixtures with FakerPHP](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/fakerphp.md#generate-reproducible-tax-numbers-for-several-countries).
- The Laravel and Symfony guides explain when to parse a VAT number before an [optional VIES check](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/online-verification.md#check-a-registration).

### Fixed

- Clarify the age unit in two Kyrgyz validation messages. Thanks to [@Sukun088](https://github.com/Sukun088) for the suggestions in [PR #48](https://github.com/php-stdnum/php-stdnum/pull/48).
- Improve six Persian validation messages covering checksum terminology, dates, requirement availability and CNP sex mismatch. Thanks to [@kiajahan](https://github.com/kiajahan) for the [complete review of the 33-message Persian catalogue](https://github.com/php-stdnum/php-stdnum/issues/16#issuecomment-8219245997).

## [0.6.0] - 2026-12-28

php-stdnum now handles offline checks only. The core library needs no third-party runtime packages. If you use VIES, migrate the verifier on v0.5.1 before updating the core. If you use the dedicated Laravel or Symfony integration for Romanian CNPs, move to the shared rules.

### Breaking changes and migration

**Move VIES first.** Install [php-stdnum/online](https://github.com/php-stdnum/online/blob/v0.1.0/docs/guide/vies.md#migrate-from-core-v051) alongside the existing client.

```sh
composer require "php-stdnum/php-stdnum:^0.5.1" "php-stdnum/online:^0.1"
```

1. Replace the client and cache observer. Supply a PSR-18 client and both PSR-17 factories for the JSON POST request and its body. Handle each verdict explicitly. Keep an undetermined check pending.
2. [Remove conditions on retired symbols](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/online-verification.md#eligible-vat-types). Version 0.6.0 removes `Stdnum\Vies`, `Stdnum\Verification` and the methods `existenceCountryCode()` and `existenceNationalNumber()` on the 27 national VAT types and `Stdnum\EU\Vat`. Checks such as `instanceof ExistenceVerifiable`, `method_exists()`, `class_exists()` and registry filters can silently skip verification.
3. Migrate or expire stored verification results while v0.5.1 can still read them. A missing enum can make `unserialize()` return `false` for the whole payload or cause PHP to discard the session. Test sessions, queues and workers before [updating the core](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/online-verification.md#check-a-registration).

**Move CNP checks to the shared adapters.** [Switch plain checks on v0.5.1](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/cnp-migration.md#update-and-roll-back) and move age and sex requirements with the upgrade.

- In Laravel, replace `CnpServiceProvider`, `CnpRule` and the `cnp` rule with `StdnumServiceProvider` and `stdnum:ro.cnp` or `IdentifierRule`.
- In Symfony, replace `StdnumRoCnpBundle`, its extension and `CnpConstraintValidator` with `StdnumBundle` and `Identifier('ro.cnp')`. In 0.6.x, constructing the old `CnpConstraint` throws a `LogicException` naming its replacement. Cached mappings can bypass that safeguard.
- The Laravel catalogues no longer include the 19 `cnp_` keys used by the old rules. A direct lookup can display the key itself. Move standalone text to application keys and [update overrides and failure codes](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/cnp-migration.md#move-the-messages). The four plain PHP `cnp.*` templates and all Symfony keys remain available.

### Masks and diagnostics

**Default masks change for 58 types.** All 298 types marked `Kind::Person` now hide every character, as do Swedish VAT and the UK UTR. Belgian RRN and BIS masks lose the dot. Italian VAT shows only the check digit. Most IBANs show the country and last four characters. [Some accounts show only the country](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/serialization.md#what-a-mask-shows).

All 606 registered types support `$number->mask()`. A [custom pattern](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/serialization.md#choose-visible-positions) uses one `*` to hide or `#` to copy each Unicode code point in `compact()`. It must change the text and can reveal more than the default. Review snapshots, framework displays and cache keys.

`print_r()` and `var_dump()` hide the value for 45 additional types. Most VAT types and `EU\Eori` can still reveal personal data. String conversion, JSON, serialization, storage and [other dumpers](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/serialization.md#protect-diagnostics-and-application-data) still expose full values.

### Age checks and public contracts

A CNP starting with 7 or 8 omits the century. By default, `PersonalRequirements` checks every possible birth date. If all dates qualify, the check passes. If none qualify, it returns `requirement_mismatch`. A split decision gives `requirement_unavailable`. [`allowInferredBirthDate: true`](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/personal-requirements.md#romanian-cnp-without-a-stated-century) allows the most recent date for age limits only. Exact date comparisons still consider every candidate.

Framework rules use the current UTC day on each call. Pass `now` to use a local day for parsing and comparison. In plain PHP, pass the same instant to the parser and `failure()`. An explicit `at` changes only the comparison day.

`RO\Cnp\Cnp` now implements `Contract\EncodesBirthDateCandidates` and the new `Contract\InfersBirthDate`. The `NationalVatNumber` contract and canonical values are unchanged. See [which interfaces applications can implement](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/compatibility.md#implement-an-interface-in-your-application). Review direct uses of seven adapter classes and `Registry::flush()` now marked `@internal`.

### Frameworks and fixes

- Laravel registers the rule when the application resolves a validator. Applications without the validation provider can boot. `IdentifierCast` now rejects extra arguments such as `:ro.cnp,masked`. Pass only the selector.
- Symfony applications can decorate Doctrine’s connection factory with `stdnum.doctrine.enabled` turned on. `php bin/console config:dump-reference stdnum` explains each setting and the component it needs.
- The FakerPHP provider distinguishes an unknown selector from a registered type without a generator.
- Framework adapters, EU VAT validation and single-country detection avoid repeated registry scans. Five validators can accept a value without loading the catalogue of unsupported types.
- The inventory links to the published API guide. Registry descriptions, reference pages, the generation catalogue and four error messages have corrected spacing.

### Community translations

Each of the 76 catalogues now has 33 source messages, down from 52. The v0.5.1 reviews led to 54 corrections after that release. Thank you to [@johnprox](https://github.com/php-stdnum/php-stdnum/pull/28) for 19 in Uzbek, [@ffe111](https://github.com/php-stdnum/php-stdnum/issues/16#issuecomment-8036842924) for 22 in Thai ([PR #29](https://github.com/php-stdnum/php-stdnum/pull/29)) and [@mahmoodmohamad](https://github.com/php-stdnum/php-stdnum/pull/30) for 13 in Arabic ([PR #31](https://github.com/php-stdnum/php-stdnum/pull/31)). All 32 corrections to active messages carry over, eight in Uzbek, 21 in Thai and three in Arabic. The other 22 applied to the retired Laravel messages.

### Upgrade and rollback

Follow the [upgrade checklist](https://github.com/php-stdnum/php-stdnum/blob/v0.6.0/docs/guide/compatibility.md#upgrading-from-v051). Save the application code, `composer.json` and `composer.lock` together at each step. Use this command for the offline library alone.

```sh
composer require "php-stdnum/php-stdnum:^0.6"
```

After migrating any existing VIES checks, install both packages together.

```sh
composer require "php-stdnum/php-stdnum:^0.6" "php-stdnum/online:^0.1"
```

To roll back, restore the application code and both Composer files together, then run `composer install`. In either direction, isolate queues by version, clear stale caches before Composer runs application scripts, rebuild validation metadata and policies, restart workers and test the forms again.

## [0.5.1] - 2026-12-23

### Changed

- The [conversion guide](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/european-business.md) explains when a French VAT number yields no SIREN and which fields to keep for a reverse conversion. The [VIES guide](https://github.com/php-stdnum/php-stdnum/blob/v0.5.1/docs/guide/online-verification.md) distinguishes a negative registration result from an inconclusive check. Neither proves a number is malformed.
- Review snapshots of registry explanations and the generation catalogue. The wording now distinguishes what validators accept from what generators produce. Validation, detection, conversions, seeded output and localized messages are unchanged.

### Fixed

- The internal Italian tax code helper now passes one byte to `ord()` even when tests call it with invalid arguments. Normal validation already supplied one byte.

### Testing

- Privacy tests report PHP deprecations while continuing to inspect exception traces. CI now runs the PHP 8.6 suite with Illuminate 13 and tests a Laravel 13 application on PHP 8.6.

### Upgrade notes

If `composer.lock` pins v0.5.0 and your constraint is `^0.5.0`, run `composer update php-stdnum/php-stdnum`. Review and commit the updated lock file.

## [0.5.0] - 2026-12-22

Extract a French company’s SIREN from an establishment’s SIRET. To reconstruct the SIRET, keep the five-digit NIC, including its leading zeros.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\FR\Siret;

$site = Siret::parse('001 234 566 00014');
$company = $site->toSiren();
echo $company->value(), PHP_EOL; // 001234566
echo $company->toSiret($site->nic)->value(), PHP_EOL; // 00123456600014
```

### Added

- The [conversion guide](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/relationships.md) covers 302 new operations and 317 in total. Directions and representations count separately. One method can serve several profiles. Examples include national and EU VAT numbers, customs records, IBANs and domestic accounts, securities, trade items and publication identifiers.
- Compare SEPA creditor identifiers independently of the business code and construct related test fixtures. Review Eurostat correspondences between NACE editions. A class can have zero, one or several matches.
- Paraguay’s `Cedula::toRuc()` supports the numeric civil series below 50,000,000. It returns `null` for the separate higher series.
- North Macedonia’s `Jmbg::toEdb()` requires explicit citizenship. Only `Iso::MK` enables the citizen route.

Conversions run offline when you call them. Some require extra context or return `null` for a valid source. A structural match cannot establish registration, ownership or citizenship. The core still has 606 identifier types, 594 native generators and no third-party runtime dependencies.

### Changed

- IMEI objects now omit digits from `print_r()` and `var_dump()`, including after conversion from MEID. Explicit value access, string conversion, JSON, native serialization and `var_export()` still expose the digits.

### Documentation

- Try the [PHP recipes](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/recipes.md) for validation, encoded fields and personal requirements. Expanded examples cover registry queries, ambiguous detection, localized errors, offline VIES testing and [Laravel, Symfony, Doctrine and FakerPHP](https://github.com/php-stdnum/php-stdnum/blob/main/docs/README.md#integrations).
- The maintainer reviewed all 52 validation messages in both English and Romanian for v0.4.0. All 76 catalogues are unchanged. [Community review](https://github.com/php-stdnum/php-stdnum/issues/16) remains open for the other 74 locales.

### Upgrade notes

Composer keeps `^0.4` below 0.5.0. Run `composer require "php-stdnum/php-stdnum:^0.5.0"` and follow the [upgrade guide](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/compatibility.md#upgrading-from-v040). Review any tests that capture IMEI diagnostics.

## [0.4.0] - 2026-12-19

Read fields encoded in an identifier and check personal requirements after parsing. The core still works offline with 606 registered types, 594 native generators and no third-party runtime packages.

### Added

- Read [components](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/api.md#discover-encoded-components) on 159 types with new methods. Examples include bank and branch codes in IBANs, company registration fields, document controls and partial dates. Availability depends on layout and period. The [inventory](https://github.com/php-stdnum/php-stdnum/blob/main/IDENTIFIERS.md) marks all 189 types with semantic access.
- Compare a birth date, inclusive age bounds or encoded sex in [plain PHP](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/api.md#comparing-personal-fields), Laravel and Symfony. A known mismatch and an unavailable reading have distinct outcomes and messages in all [76 locales](https://github.com/php-stdnum/php-stdnum/blob/main/docs/development/translations.md#bundled-locales). Fluent review of the new translations is pending.
- Constrain eleven more [native generators](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/generation.md#optional-age-bounds) by age. Chinese RIC and Estonian isikukood also accept an explicit birth date and encoded sex. South African identity numbers accept an encoded sex option.

### Fixed

- Ghanaian organisational TIN validation now enforces the documented ASCII alphabet in every locale. Some single-byte locales previously allowed non-ASCII bytes that could prevent JSON encoding. ASCII lowercase still normalizes to uppercase and leading zeros are preserved.
- Swiss VAT, IMO ship numbers and grouped Spanish CUPS now recognize ASCII case variants consistently, including lowercase `i` under Turkish locales. Malformed letters in ASCII fields consistently produce format errors before length or EU VAT routing checks.
- Plain PHP message overrides now recognize reserved tokens such as `:INPUT` consistently across character locales.

### Upgrade notes

- Composer keeps `^0.3` below 0.4.0. Run `composer require "php-stdnum/php-stdnum:^0.4.0"` and review the [upgrade guide](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/compatibility.md#upgrading-from-v030). The new generator arguments are optional and follow the existing ones.
- Check stored Ghanaian organisational TINs for non-ASCII bytes before upgrading. Malformed values can now fail revalidation, including during native PHP restoration.
- Call component methods explicitly. The new fields leave canonical strings and JSON unchanged. Review [serializer ordering and custom field discovery](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/serialization.md#choose-the-normalizer-deliberately). A restored [CURP](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/mx.md#mx-curp-provenance) from an older implicit detection scan can retain the original scan day.
- Isolate [Symfony validator metadata](https://github.com/php-stdnum/php-stdnum/blob/main/docs/integrations/symfony.md#cached-constraints) per release or clear and rebuild it on upgrade and rollback. Restart workers before traffic. This includes compiled plain constraints on Symfony 6.4 and 7.4. Stale mappings can skip a new policy. Protect cached requirements as personal data.

## [0.3.0] - 2026-12-18

Display validation failures in the reader’s language in plain PHP, Laravel or Symfony. To upgrade from v0.2.1, run `composer require "php-stdnum/php-stdnum:^0.3.0"`. Composer keeps `^0.2` below 0.3.0. Review custom messages and text snapshots. Continue to use typed reasons and violation codes for application logic.

### Added

- Present typed validation failures in plain PHP with the optional, immutable [ValidationMessages API](https://github.com/php-stdnum/php-stdnum/blob/v0.3.0/docs/guide/localization.md). Supply partial overrides or your own locales without adding runtime dependencies.
- Use 76 bundled locales across 73 primary language codes, including all 24 official EU languages, in plain PHP, Laravel and Symfony. Dedicated Romanian CNP integrations can load translations independently. The 74 additional translations were AI-drafted and independently AI-reviewed. Fluent human review remains outstanding, and [corrections are welcome](https://github.com/php-stdnum/php-stdnum/blob/v0.3.0/docs/development/translations.md#review-and-corrections).

### Changed

- English CNP messages now describe required sex and calculated age. Laravel localizes `:requirement` even in custom messages. `CnpServiceProvider::MESSAGE` keeps its original value while the provider uses a private default marker. Direct `CnpRule::failureMessage()` calls retain legacy English except for size refusals.
- Symfony's bundled CNP messages in the `validators` domain omit `{{ reason }}` and `{{ expected_gender }}` from display. Both parameters remain available to application translations. Set the same domain on standalone Validator builders. Without a usable catalogue the injected validator falls back to legacy English and Serializer reads the generated English XLIFF. [Upgrade notes and fallback behavior](https://github.com/php-stdnum/php-stdnum/blob/v0.3.0/docs/guide/compatibility.md#upgrading-validation-messages-from-v021)

### Fixed

- Clarify validation refusals, Resource input errors and Romanian checksum wording. Applications can continue to override the original Symfony phrases. Without a catalogue, literal Form and CNP paths retain the original English text.
- Laravel validation defaults now use a neutral field label when framework interpolation could expose submitted data. Keep Laravel patched and review custom messages and application logging.

## [0.2.1] - 2026-12-08

### Fixed

- Italian Codice Fiscale now returns `VALLECROSIA AL MARE` for birthplace code `L599` following the official rename on 14 May 2026. The updated label also applies to births before the rename. Existing fiscal codes retain their validity and canonical form. [PR #12](https://github.com/php-stdnum/php-stdnum/pull/12)

## [0.2.0] - 2026-12-04

This release corrects how Romanian CNPs handle birth dates and age, and how four other identifiers use the reference date during detection. Applications that derive dates, make age-based decisions or rely on a unique detection match should review the [county-code migration guide](https://github.com/php-stdnum/php-stdnum/blob/v0.2.0/docs/reference/ro.md#migrating-county-code-handling-from-v010).

### Fixed

- Romanian CNP age uses the local calendar date of an explicit reference, including throughout the birthday. With no reference, the current UTC day applies. The procedural, Laravel and Symfony age checks use one reference for parsing and age calculation. [Issue #5](https://github.com/php-stdnum/php-stdnum/issues/5) · [PR #6](https://github.com/php-stdnum/php-stdnum/pull/6)
- Detection forwards its resolved reference to Chinese resident identity cards, South Korean resident registration numbers, Mexican CURPs and Taiwanese tax codes. Direct validation and the ranking algorithm keep their existing behaviour. [Issue #7](https://github.com/php-stdnum/php-stdnum/issues/7) · [PR #8](https://github.com/php-stdnum/php-stdnum/pull/8)
- Romanian CNP county code 47 now follows ordinary date validation. Otherwise-valid values previously rejected by the historical cutoff may pass. Code 48 retains its admission boundary and earlier-century fallback. Native generation for explicit 47 and 48 still ends on 3 August 1979 and requires the requested birth date to parse back exactly. [Issue #9](https://github.com/php-stdnum/php-stdnum/issues/9) · [PR #10](https://github.com/php-stdnum/php-stdnum/pull/10)

### Compatibility and migration

- A county-47 CNP with sex category 7 or 8 can resolve to a different birth century. At 4 December 2026 UTC, synthetic `7080615471238` yields 15 June 2008 (age 18) as its preferred date. In v0.1.0 it yielded 15 June 1908 (age 118). Review cached or persisted birth dates, ages and decisions that use them. Canonical digits, serialized field layouts and geographic metadata are unchanged.
- Detection credits county 48 with checksum and embedded-date evidence. A previously unique top candidate can now tie, in which case `best()` returns `null`. A constrained foreign-resident fixture request for county 47 can now fail if the inferred century changes the requested date. [Examples and migration steps](https://github.com/php-stdnum/php-stdnum/blob/v0.2.0/docs/reference/ro.md#migrating-county-code-handling-from-v010)

### Documentation and maintenance

- Added searchable catalogue links, callable examples for IBAN, CNP, ISBN and Swiss AHV, and worked guides for EU supplier onboarding, CSV imports and seeded fixtures. [PR #2](https://github.com/php-stdnum/php-stdnum/pull/2)
- Documented reproducible performance, memory and installed-footprint measurements for **v0.1.0**. [Performance guide](https://github.com/php-stdnum/php-stdnum/blob/v0.2.0/docs/guide/performance.md) · [PR #4](https://github.com/php-stdnum/php-stdnum/pull/4)
- Refreshed upstream coverage mappings and pinned fixture download tooling. Updated the GitHub release action. [PR #3](https://github.com/php-stdnum/php-stdnum/pull/3) · [PR #1](https://github.com/php-stdnum/php-stdnum/pull/1)

### Installation and upgrade

Install v0.2.x, or update an existing application's `^0.1.0` requirement to allow the new minor version, with `composer require "php-stdnum/php-stdnum:^0.2.0"`.

[Full changelog from v0.1.0 to v0.2.0](https://github.com/php-stdnum/php-stdnum/compare/v0.1.0...v0.2.0)

## [0.1.0] - 2026-12-03

### Added

- Validate, parse and format 606 standardized identifiers on 64-bit PHP 8.3, 8.4, 8.5 and 8.6. The core requires no third-party packages. [Identifier inventory](IDENTIFIERS.md)
- Inspect typed reasons for invalid input, normalize identifiers to canonical text and rank possible matches within an explicit country, region or kind.
- Generate deterministic test data for 594 identifiers with native Fakers. The inventory describes each generation domain and the 12 validator-only contracts.
- Use Laravel validation, Eloquent casts and HTTP resources, Symfony validation, Forms and Serializer, and Doctrine DBAL types. FakerPHP applications can register an optional provider.
- Read and store registered identifiers canonically through native PHP and framework integrations. Select a mask explicitly for display. Validation errors and diagnostic surfaces retain their input protections.
- Check eligible VAT registrations with an optional VIES client. Offline validators document their source rules, scope and known limitations. [Provenance register](PROVENANCE.md)

[Unreleased]: https://github.com/php-stdnum/php-stdnum/compare/v0.6.0...main
[0.6.0]: https://github.com/php-stdnum/php-stdnum/compare/v0.5.1...v0.6.0
[0.5.1]: https://github.com/php-stdnum/php-stdnum/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/php-stdnum/php-stdnum/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/php-stdnum/php-stdnum/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/php-stdnum/php-stdnum/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/php-stdnum/php-stdnum/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/php-stdnum/php-stdnum/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/php-stdnum/php-stdnum/releases/tag/v0.1.0
