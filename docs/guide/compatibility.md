# Installation and compatibility

This guide targets the upcoming v0.6.0 release. For the published series, use the [v0.5.1 guide](https://github.com/php-stdnum/php-stdnum/blob/v0.5.1/docs/guide/compatibility.md). After release, install the offline library with

```sh
composer require "php-stdnum/php-stdnum:^0.6"
```

## Core requirements

| Component | Requirement |
| --- | --- |
| PHP | 64-bit, Composer constraint `^8.3`. Tested on PHP 8.3, 8.4, 8.5 and 8.6. |
| Extensions | `ctype` and `json` |
| Third-party runtime packages | None for offline validation, formatting, detection, conversion and native generation |

Use `composer check-platform-reqs --no-dev` under the PHP binary that will run your application.

## What can change between releases

The [API guide](../reference/api.md) lists what the compatibility promise covers. During 0.x, the version number tells you what to expect:

| Release | What it can contain |
| --- | --- |
| Patch, such as 0.6.1 | Compatible fixes. A fix can restore a documented rule, so a number that an earlier version judged wrongly can get a different result. |
| Minor, such as 0.7.0 | New types, methods and options. A minor release can also change or remove a selector, a named argument, a representation, a failure reason or another documented contract. This page then gives the upgrade steps. |

Composer keeps `^0.6` below 0.7.0, so you decide when to move to the next minor version. Read the [changelog](../../CHANGELOG.md) first and commit the updated `composer.lock` in your application.

- **Seeds** reproduce a value within one package version. A later version can generate a different value. [Reproduce a fixture](generation.md#reproduce-a-failed-fixture)
- **Security fixes** go to the latest release only. [Security policy](../../SECURITY.md)

### Write code that survives an update

- **Compare the class and `value()`.** Use `$a::class === $b::class && $a->value() === $b->value()`. The `==` operator also compares internal state. Two `Stdnum\RO\Cnp\Cnp` objects parsed from the same text can differ because each keeps its reference time.
- **Add a `default` arm to a `match` on an enum.** A minor release can add a case, such as a new failure reason or format.
- **Decide on `$reason` or the violation code, not on the message.** The wording of exception messages and translations can change. Message keys are part of the promise, including the English phrases that serve as keys in [Symfony](../integrations/symfony.md#translation-discovery-and-application-overrides).
- **Catch exceptions, do not create them.** Their constructors and factory methods serve the library. `Stdnum\RO\Cnp\Exception\InvalidCnpException` is the only concrete one that you can extend. In a class of your own, throw your own exception.
- **Replace deprecated names.** A deprecated name still works. Its PHPDoc carries `@deprecated` with the replacement, and the [changelog](../../CHANGELOG.md) lists it under Deprecated. A later minor release can remove it. `Stdnum\RO\Cnp\Symfony\CnpConstraint` is different. The package keeps it as a migration guard in v0.6.x. Its constructor throws a `LogicException` naming the replacement. [Migrate old attributes and clear cached metadata](cnp-migration.md#symfony).

### Implement an interface in your application

Use the interfaces in `Stdnum\Contract` in type declarations and `instanceof` checks. Three methods also accept a class of your own.

| Your class implements | It works with |
| --- | --- |
| `EncodesBirthDate` | `Stdnum\Semantic\CivilAge::years()` |
| `Validator` and `EncodesBirthDate`, `EncodesBirthDateCandidates`, `InfersBirthDate` or `EncodesSex` | `Stdnum\Semantic\PersonalRequirements::failure()` |
| `InvalidReason`, as a string-backed enum | `Stdnum\Localization\ValidationMessages::message()`, which returns its general message for your reason |

The registry lists only the types of this package. Detection, `Stdnum\Integration\IdentifierPresenter`, `Stdnum\EU\Vat::fromNational()` and the framework adapters therefore do not accept your class, even if it implements the same interfaces.

A minor release can add a method to an interface. PHP then stops with an error until your class has the method too. The upgrade steps on this page name the interface.

Contributors apply the [version and compatibility policy](../development/releasing.md#version-and-compatibility-policy).

## Upgrading from v0.5.1

Composer keeps `^0.5` below 0.6.0. Version 0.6 removes the VIES client with its contracts in `Stdnum\Vies` and `Stdnum\Verification`, and the Laravel and Symfony integrations that served only the Romanian CNP, including 19 Laravel translation keys.

- **Applications that use neither** can move directly to `^0.6` once published. Parsing, detection, generation, canonical text and identifier serialization retain their existing contracts. Read the points about masks, debug output and age limits below. Check reflection-based integrations for the two [removed VAT methods](online-verification.md#eligible-vat-types).
- **Applications that use the rule `cnp`, `CnpRule`, `CnpConstraint`, `CnpServiceProvider` or `StdnumRoCnpBundle`** must [move to the shared rules](cnp-migration.md). The page has the search commands, the new code, the messages and a list of leftovers that fail without an error.
- **Code that reads a Laravel key such as `stdnum::validation.cnp_summary`** can now display the key itself. [Migrate direct lookups and overrides](cnp-migration.md#move-the-messages) even if you already use `stdnum:ro.cnp`. Plain PHP message IDs and Symfony translation keys are unchanged.
- **Applications that display registry explanations or the [generation catalogue](../reference/faker-quality.md)** should review their snapshots. Many of these texts gained missing spaces.
- **Applications that use VIES** should first [migrate the verifier](online-verification.md#check-a-registration) on v0.5.1. Account for the new verdicts, observer signature and cache policy. [Remove every condition on a retired name](online-verification.md#eligible-vat-types), including `instanceof`, `method_exists`, `class_exists` and registry filters. After the upgrade they silently skip verification. Migrate or expire old verification objects in sessions and queues before switching versions. Check direct and transitive constraints with `composer why php-stdnum/php-stdnum` before updating the core.
- **Code that uses the output of `print_r()` or `var_dump()`**, such as a test or a cache key, no longer finds the number of 45 more types in it, for example `RO\Cnp\Cnp` and `US\Ssn`. Two different CNP objects now give the same `print_r()` text, so neither text makes a reliable key. Use opaque cache keys scoped to the tenant, identifier type and purpose. Raw values in shared keys can reach logs and telemetry. Value access, string conversion, JSON, native serialization and `var_export()` still expose it. [What a debug dump shows](serialization.md#protect-diagnostics-and-application-data)
- **Code that checks, stores or compares masked text** can get a different result. The mask of 56 types now hides every character, for example `RO\Cnp\Cnp`, `PL\Pesel\Pesel`, `US\Ssn` and `RO\Vat`. The Italian VAT number keeps only its control digit. An IBAN keeps its country and, for most accounts, its last four characters. The masks of the Belgian RRN and BIS numbers lose their dot. All others keep their length. `mask()`, `format(…::Masked)`, the presenter, Laravel resources and the Symfony normalizer all use the new masks. Use a [custom pattern](serialization.md#choose-visible-positions) only after reviewing the disclosure. [What a mask shows](serialization.md#what-a-mask-shows)
- **Age limits and birth dates for a CNP that starts with 7 or 8.** `PersonalRequirements` now compares every possible birth date. An age limit or an exact `birthDate` that gave `requirement_unavailable` can now succeed or give `requirement_mismatch`, for example when every possible date belongs to an adult. For an age limit, the new option `allowInferredBirthDate` uses the most recent possible date. No other type changes. [Example](personal-requirements.md#romanian-cnp-without-a-stated-century)
- **Laravel applications** should check the arguments of `IdentifierCast`. An argument after the selector, such as `:ro.cnp,masked`, now throws an exception. Earlier versions ignored it.

Review and commit the application, `composer.json` and `composer.lock` together at each step. For a rollback restore all three, run `composer install`, rebuild the destination container and serializer metadata, and restart workers. Keep verification data separate across versions.

## Upgrading from v0.5.0

The `^0.5.0` constraint already allows v0.5.1. If your application locks v0.5.0, `composer install` keeps that version. Run `composer update php-stdnum/php-stdnum` and check the result with `composer show php-stdnum/php-stdnum`.

Review snapshots if you display registry explanations or the [generation catalogue](../reference/faker-quality.md). The wording changed. Localized validation messages and seeded identifiers are unchanged. Run your tests and commit the updated `composer.lock`. To roll back, restore the previous lock file and run `composer install`.

## Upgrading from v0.4.0

Composer keeps `^0.4` below 0.5.0. In your application, run `composer require "php-stdnum/php-stdnum:^0.5.0"` and check the resolved version with `composer show php-stdnum/php-stdnum`. Review the changes to `composer.json` and `composer.lock`, run your tests and commit both files together. To roll back, restore the previous application code, manifest and lock file, then run `composer install`.

- Call [conversions](relationships.md) explicitly. Parsing, detection and hydration do not perform them automatically. Keep any fields needed to reconstruct the original, such as a French establishment’s five-digit NIC.
- Update tests that capture `print_r()` or `var_dump()` output for IMEI objects. Both now omit the digits. Value access, string conversion, JSON, native serialization and `var_export()` still expose them.

## Upgrading from v0.3.0

Composer keeps `^0.3` below 0.4.0. To move to v0.4.x, run `composer require "php-stdnum/php-stdnum:^0.4.0"`. To go directly to v0.5.x, use `composer require "php-stdnum/php-stdnum:^0.5.0"` and also review [upgrading from v0.4.0](#upgrading-from-v040). Check the resolved version with `composer show php-stdnum/php-stdnum` and commit the updated application lock file. For a rollback, restore the previous manifest and lock together.

- **Existing calls.** The new [component methods](../reference/api.md#discover-encoded-components) are opt-in. Preserve existing positional or named calls to `fake()`. The [new generator options](generation.md#dates-and-type-specific-options) are trailing and optional. A fixed seed also needs the same options and reference day to reproduce a date-dependent fixture.
- **[Ghanaian organisational TINs](../reference/gh.md#gh-organisational-tin-provenance).** Some single-byte `LC_CTYPE` settings previously admitted non-ASCII bytes. Within the input limit, these now give `InvalidFormat` before length and series checks. Detection omits this candidate and native PHP restoration revalidates the text. Review affected records against the original source before reloading them. Valid ASCII values keep their uppercase canonical form and all zeros.
- **Other locale-sensitive inputs.** Check any saved raw Swiss VAT or IMO labels for non-ASCII substitutes for `I`. Lowercase ASCII `i` now works consistently there and in grouped Spanish CUPS. The canonical forms are unchanged. Non-ASCII bytes in an EU VAT prefix or in short GB UPN, Indian EPIC or TAN, Mauritian NID, Portuguese citizen card, Singapore FIN or NRIC and US PTIN inputs now give `InvalidFormat` consistently.
- **Plain PHP message overrides.** Review [reserved tokens](../development/translations.md#punctuation-and-visible-text) in application templates. In Turkish single-byte locales, an override containing text such as `CNP:INPUT` could previously pass validation. It now raises `InvalidArgumentException` when constructing the presenter.
- **Personal requirements.** Configure [comparisons](../reference/api.md#comparing-personal-fields) separately from parsing. Decide how to handle insufficient evidence, such as a date with no definitive century. Both a mismatch and an unavailable reading fail a requested framework check. Review [message overrides](localization.md#display-a-contextual-comparison) for the two new outcomes.
- **Stored values.** Canonical text, JSON and database columns carry no extra fields. Check custom serializers that enumerate methods and keep expected personal details out of diagnostics. Native PHP restoration revalidates the object. An older [CURP](../reference/mx.md#mx-curp-provenance) from an implicit detection scan can retain the original scan day. A fresh implicit scan supplies no bound for date extraction.
- **Symfony deployments.** On upgrade and rollback, [isolate or rebuild validator metadata](../integrations/symfony.md#cached-constraints) with the destination release. Include shared pools and compiled mappings. Restart workers and check a known policy failure before serving traffic. Stale metadata can silently skip a newly configured requirement.

## Upgrading validation messages from v0.2.1

Composer keeps `^0.2` below 0.3.0. To move specifically to v0.3.x, run `composer require "php-stdnum/php-stdnum:^0.3.0"`. For later versions, also review the changes in [v0.4.0](#upgrading-from-v030) and [v0.5.0](#upgrading-from-v040) up to your target version.

Version 0.3.0 adds [optional plain PHP messages](localization.md) and expands the native framework catalogues. No new runtime package is required. Review text snapshots and any custom messages that mix languages. Keep program decisions tied to typed reasons and violation codes. Validation, normalization, generation, exception contracts, FakerPHP, Doctrine and VIES behavior are unchanged.

- **[Laravel](../integrations/laravel.md#messages-and-reasons)** now uses a neutral field label in default validation messages when framework interpolation could expose submitted data. Keep Laravel patched and review custom messages and application logging.
- **[Symfony](../integrations/symfony.md#translation-discovery-and-application-overrides)** keeps the original English phrase keys for builder-only and Form errors. Check the `validators` domain, including on a standalone Validator builder.
- **The separate CNP rules** existed until v0.5.1. [Move them to the shared rules](cnp-migration.md) when you go to v0.6.0.

Without a usable Symfony catalogue, literal keys may surface as English messages. The injected generic validator falls back to legacy English. Serializer reads the generated English XLIFF. Test native fallback settings independently of the plain PHP locale resolver.

## Application profiles

Install the framework components your application uses. The table records the combinations exercised by php-stdnum. Upstream projects publish their own support policies.

| Integration | Locally tested combinations | PHP 8.6.1 coverage |
| --- | --- | --- |
| [Laravel](../integrations/laravel.md) | Laravel 12 on PHP 8.3–8.5 and Laravel 13 on PHP 8.3–8.6 | Laravel 13.46.0 |
| [Symfony](../integrations/symfony.md) | Symfony 6.4 and 7.4 on PHP 8.3–8.5, Symfony 8.1 on PHP 8.4–8.6 and Symfony 8.2 on PHP 8.4 | FrameworkBundle, Form and Serializer 8.1.15 |
| [Doctrine](../integrations/doctrine.md) | DBAL 3.10 and 4.5 on PHP 8.3–8.5, DBAL 4.5 with ORM 3 on PHP 8.6, plus DBAL 4.6.0 with ORM 3.8.0, DoctrineBundle 3.4.2 and FrameworkBundle 8.1.15 on PHP 8.4 | DBAL 4.5.1 and ORM 3.8.0 on SQLite, without DoctrineBundle |
| [FakerPHP](../integrations/fakerphp.md) | FakerPHP 1.24.0 and 1.24.1 | Both versions |

The [Laravel support policy](https://laravel.com/docs/13.x/releases#support-policy) lists PHP 8.2–8.5 for Laravel 12 and PHP 8.3–8.6 for Laravel 13 (checked December 23, 2026). The [local application matrix](../development/testing.md#local-application-matrix) covers all seven pairs within the library's PHP range. Its extra PHP 8.4 profile checks Laravel 13 with FakerPHP 1.24.1. The [library test jobs](../development/testing.md#ordinary-checks) select individual Illuminate components for development. The core requires no framework.

Laravel 11 retains legacy code compatibility outside the supported matrix. The Composer conflict floor admits Laravel 10, which has no qualified release profile.

The supported Symfony component families are 6.4, 7 and 8. Symfony 8 requires PHP 8.4 or newer. Choose matching component versions for the application. Forms, Serializer and Doctrine each have their own activation settings.

Doctrine uses DBAL `^3.10 || ^4.5` with optional ORM 3 and compatible DoctrineBundle. DoctrineBundle 3 requires PHP 8.4 or newer. SQLite and selected PostgreSQL and MariaDB configurations have been tested. Oracle MySQL remains unverified. The standard DoctrineBundle connection-local type provider is supported. Custom replacement providers are unsupported. The guard rejects wrong-class resolution and prohibited aliases. Missing registrations can instead produce an unknown-type error during conversion. Consult the integration guide for configuration and schema limits. [Doctrine setup](../integrations/doctrine.md) · [Exact host combinations](../../tests/Integration/run-host-matrix.py)
