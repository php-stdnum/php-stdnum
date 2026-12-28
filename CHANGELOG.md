# Changelog

Changes follow [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Removed

- **Breaking change.** VIES verification moves to [php-stdnum/online](https://github.com/php-stdnum/online). This removes `Stdnum\Vies`, `Stdnum\Verification` and the `existenceCountryCode()` and `existenceNationalNumber()` methods on the 27 national VAT types and `Stdnum\EU\Vat`. [Migrate the client, verdicts and cache](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/online-verification.md#check-a-registration) on v0.5.1 before updating the core.
- **Breaking change.** The Laravel and Symfony integrations that served only the Romanian CNP are gone. `Stdnum\Laravel\StdnumServiceProvider` and `Stdnum\Symfony\StdnumBundle` check a CNP like every other type, with limits on age, birth date and sex. [Move a CNP check](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/cnp-migration.md)
  - Laravel: the rule `cnp`, `RO\Cnp\Laravel\CnpRule` and `RO\Cnp\Laravel\CnpServiceProvider`. The name `cnp` is now free for a rule of your own.
  - The Laravel catalogues no longer include the 19 `cnp_` keys. [Move direct lookups and overrides](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/cnp-migration.md#move-the-messages) to application messages or the shared rules’ reason keys. The four dotted `cnp.*` IDs in plain PHP stay available.
  - Symfony: `RO\Cnp\Symfony\CnpConstraintValidator`, `RO\Cnp\Symfony\StdnumRoCnpBundle` and its extension. `RO\Cnp\Symfony\CnpConstraint` no longer validates. Its constructor throws in v0.6.x so Symfony’s attribute filter cannot silently drop the old check.
- Offline validation, canonical values and the `NationalVatNumber` contract are unchanged. [Upgrade from v0.5.1](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/compatibility.md#upgrading-from-v051)

### Added

- Every registered identifier now supports `mask()` and `mask(pattern: ...)`. The default matches the existing masked presentation. A [custom pattern](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/serialization.md#choose-visible-positions) can reveal different characters. `IdentifierPresenter::mask()` accepts the same patterns.
- `PersonalRequirements` has the option `allowInferredBirthDate`. A CNP that starts with 7 or 8 does not state the century of birth. With the option, an age limit uses the most recent possible date, as the removed CNP rules did. [Example](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/personal-requirements.md#romanian-cnp-without-a-stated-century)
- `PersonalRequirements` works without a reference day. It then compares with the current day of each check, also in a worker that runs for weeks.
- `RO\Cnp\Cnp` lists its possible birth dates through `Contract\EncodesBirthDateCandidates`. The new interface `Contract\InfersBirthDate` adds the date that a type prefers. Only `RO\Cnp\Cnp` implements it.
- A guide shows [which interfaces you can implement](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/compatibility.md#implement-an-interface-in-your-application) in your application and which methods accept your class.

### Changed

- **The mask of every type that lists `Kind::Person` now hides every character.** This changes 54 types, such as `RO\Cnp\Cnp`, `PL\Pesel\Pesel`, `US\Ssn` and `RO\Vat`. The masks of `SE\Vat` and `GB\Utr` now hide everything too. The first and last characters that stayed visible could state a sex, a century or a region. `mask()`, `format()` with a `Masked` case, the presenter, Laravel resources and the Symfony normalizer use the new masks. Canonical values, string conversion, JSON and stored values do not change. [What a mask shows](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/serialization.md#what-a-mask-shows)
- The mask of an Italian VAT number keeps only the control digit. The three digits before it name the provincial office that issued the number.
- The mask of an IBAN keeps the country and the last four characters, such as `DE****************5140`, so people can recognise their own account. Before, it kept the first and the last character. For Brazil, Iceland, Mauritius and Seychelles, for Nordea personal accounts in Sweden and for Polish individual tax accounts and social insurance accounts, it keeps only the country.
- `PersonalRequirements` now compares an age limit or an exact birth date with every possible birth date of a CNP that starts with 7 or 8. If all of them meet the requirement, the check succeeds. If none does, it reports `requirement_mismatch`. Before, it always reported `requirement_unavailable`. Belgian numbers already worked this way. No other type changes.
- Accepting a UK VAT number, a UTR, a Czech birth number, a Lithuanian personal code or an Indian GSTIN no longer loads the catalogue of unsupported identifiers. Results are unchanged.
- The 21 updated Thai messages use more familiar words for identifiers and check characters, the usual verb for filling in a form and a clearer configuration error. Thanks to native speaker [@ffe111](https://github.com/ffe111) for the [suggestions](https://github.com/php-stdnum/php-stdnum/issues/16#issuecomment-8036842924).
- Eight Uzbek messages use standard technical terms and explain more clearly when an identifier gives too little information. Thanks to native speaker [@johnprox](https://github.com/johnprox) for reviewing all 52 messages in [PR #28](https://github.com/php-stdnum/php-stdnum/pull/28).
- Three Arabic messages clarify input length limits and the required PHP class. Thanks to [@mahmoodmohamad](https://github.com/mahmoodmohamad) for reviewing the Arabic catalogue in [PR #30](https://github.com/php-stdnum/php-stdnum/pull/30).
- These 32 updates come from 54 community corrections to the v0.5.1 catalogues. The other 22 improved messages for the retired Laravel CNP keys, including wording about age limits and sex.
- Framework adapters, EU VAT validation and detection in one country no longer search the whole registry for every value. Results are unchanged.
- Seven classes behind the framework adapters and the method `Registry::flush()` now carry `@internal`. Static analysis can now flag calls to them. Review direct uses before upgrading.
- `print_r()` and `var_dump()` now hide the number of every type that lists `Kind::Person` and not `Kind::Vat`. This adds 44 types, such as `RO\Cnp\Cnp` and `US\Ssn`. The British UTR is hidden too, because it can belong to a person. Value access, string conversion, JSON, native serialization, `var_export()` and `dump()` still show it. `EU\Eori` and most VAT types still show their number in `print_r()` and `var_dump()` too, and it can be personal. [Guide](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/serialization.md#protect-diagnostics-and-application-data)

### Fixed

- `IDENTIFIERS.md` now links to the published API guide. The Composer package does not contain the file it pointed to.
- Four error messages and three explanations in `IDENTIFIERS.md` no longer join words and numbers. The messages belong to the Austrian, Lithuanian and Slovenian generators and to the Belgian OGM/VCS check.
- Registry explanations, the [generation catalogue](https://github.com/php-stdnum/php-stdnum/blob/main/docs/reference/faker-quality.md) and the reference pages gained many missing spaces between words and numbers.
- Symfony applications can enable `stdnum.doctrine.enabled` and also decorate `doctrine.dbal.connection_factory`. Before, the container failed to compile.
- The FakerPHP provider names a registered type that has no generator. Before, the message was the same as for an unknown selector.
- A Laravel application without the framework's validation service provider can boot with the package installed. The package now registers its rule when the application resolves a validator, and again if it resolves a new one.
- `IdentifierCast` refuses an argument after the selector, such as `:ro.cnp,masked`. Before, it ignored the argument.

### Documentation

- `php bin/console config:dump-reference stdnum` now explains each setting of the Symfony bundle and the component it needs.

### Upgrade notes

- **Remove every condition on the retired names.** `instanceof ExistenceVerifiable`, `method_exists()`, `class_exists()` and registry filters that refer to them become false without an error. The application then skips the VIES check and nothing reports it. [Find these conditions](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/online-verification.md#eligible-vat-types)
- **Convert stored verification results while v0.5.1 is installed.** Without the old classes, `unserialize()` can return `false` for a whole payload and `session_start()` can discard the session. Check queues, sessions and your own storage. Restart workers after the update.
- **Replace the old CNP rules before the update reaches production.** The plain checks `stdnum:ro.cnp` and `Identifier('ro.cnp')` already run on v0.5.1. Change checks with an age or a sex together with the update. Search for the old names, move custom messages to the new keys and clear cached configuration. Isolate queues by version and rebuild policies on upgrade and rollback. The guide lists the leftovers that fail without an error, such as a translation under an old key. [Move a CNP check](https://github.com/php-stdnum/php-stdnum/blob/main/docs/guide/cnp-migration.md)
- **Review code that stores, compares or tests masked text.** Different numbers of one type now have the same mask more often. Review each display before choosing a custom pattern.
- **Keep a way back.** Commit the application with its `composer.json` and `composer.lock` at each step. To roll back, restore all three, run `composer install` and restart workers.
- **Review code that uses the output of `print_r()` or `var_dump()`, such as a test or a cache key.** It no longer contains the number of the 45 types under **Changed**, so `print_r()` gives the same text for two different numbers of one type.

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

[Unreleased]: https://github.com/php-stdnum/php-stdnum/compare/v0.5.1...main
[0.5.1]: https://github.com/php-stdnum/php-stdnum/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/php-stdnum/php-stdnum/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/php-stdnum/php-stdnum/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/php-stdnum/php-stdnum/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/php-stdnum/php-stdnum/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/php-stdnum/php-stdnum/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/php-stdnum/php-stdnum/releases/tag/v0.1.0
