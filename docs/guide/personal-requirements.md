# Birth dates, civil age and personal requirements

Use `PersonalRequirements` to check whether an identifier agrees with facts you already have. For example, a form can compare a date entered separately with the date encoded in a Polish PESEL. A match establishes consistency only. It cannot verify a person's identity, gender, residency or entitlement.

[See all 30 supported selectors](../reference/api.md#comparing-personal-fields). Seventeen types can supply a birth date and 27 can supply an encoded sex marker, with 14 supporting both. Individual layouts can leave a reading unavailable. Each example uses synthetic data and runs separately after [installation](compatibility.md).

## Read a birth date and calculate age

Parse using the intended validation day. Pass a reference day to `CivilAge::years()` to calculate completed years. These two clocks can differ. Here the birthday falls the day after the assessment.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\PL\Pesel\Pesel;
use Stdnum\Semantic\CivilAge;

$at = new \DateTimeImmutable('2026-03-01 Europe/Warsaw');
$code = Pesel::parse('06230260140', now: $at);
echo $code->encodedBirthDate()->format('Y-m-d'), PHP_EOL; // 2006-03-02
echo CivilAge::years($code, $at), PHP_EOL; // 19
echo CivilAge::years($code, $at->modify('+1 day')), PHP_EOL; // 20
```

A complete [PESEL](../reference/pl.md#pl-pesel-provenance) birth date is a civil date carried at midnight UTC. Format it directly. Converting that instant to a timezone west of UTC can display the previous day. The reference uses its own local day. A 29 February birthday advances on 1 March in a common year under the library convention. Age is `null` before birth or without a definitive date.

## Combine a known date, age limits and an encoded sex marker

Supply only the conditions your application needs. The minimum and maximum ages are inclusive. Date equality compares the year, month and day in each date's own timezone. Read the sex marker as a code defined by the register. It can be historical and provides no evidence of someone's current gender.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\PL\Pesel\Pesel;
use Stdnum\Semantic\EncodedSex;
use Stdnum\Semantic\PersonalRequirements;

$day = new \DateTimeImmutable('2026-03-01 UTC');
$number = Pesel::parse('06230260140', now: $day);
echo $number->encodedSex()->name, PHP_EOL; // Female

$check = new PersonalRequirements(
    at: $day,
    minAge: 18,
    maxAge: 19,
    birthDate: new \DateTimeImmutable('2006-03-02 UTC'),
    sex: EncodedSex::Female,
);
var_dump($check->failure($number)); // NULL

$older = new PersonalRequirements(at: $day, minAge: 20);
echo $older->failure($number)?->value, PHP_EOL; // requirement_mismatch
```

In a framework rule, parsing and comparison share the current UTC day on each call. Pass `now` to the rule to use a local day for both. In plain PHP, pass the same instant to the parser and to `failure()`. An explicit `at` on the policy overrides only the comparison day. `reference()` returns that fixed instant or the current UTC time. Empty policies, negative ages and inverted bounds throw `InvalidArgumentException`. Handle a [failed parse](usage.md#handle-invalid-input) before attempting a comparison.

| Result of `failure()` | Meaning | Possible next step |
| --- | --- | --- |
| `null` | Every requested comparison succeeded | Continue the form |
| `RequirementFailure::Mismatch` | A known difference, even if a separate field is missing | Ask the submitter to check the entries |
| `RequirementFailure::Unavailable` | The identifier cannot settle the request | Use another source of evidence |

## Handle an ambiguous century

A complete Belgian RRN can admit two historical years. A minimum age can hold for both dates even though no exact age is available. If the dates disagree about the whole condition, the comparison is unavailable.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\BE\Rrn;
use Stdnum\Semantic\CivilAge;
use Stdnum\Semantic\PersonalRequirements;

$at = new \DateTimeImmutable('2026-03-01 UTC');
$number = Rrn::fake(birthDate: new \DateTimeImmutable('1984-02-29 UTC'), seed: 42, now: $at);
foreach ($number->birthDateCandidates() as $date) {
    echo $date->format('Y-m-d'), PHP_EOL; // 1984-02-29 then 1884-02-29
}
var_dump(CivilAge::years($number, $at)); // NULL

$adult = new PersonalRequirements($at, minAge: 18);
$band = new PersonalRequirements($at, minAge: 18, maxAge: 65);
$young = new PersonalRequirements($at, maxAge: 30);
var_dump($adult->failure($number)); // NULL
echo $band->failure($number)?->value, PHP_EOL; // requirement_unavailable
echo $young->failure($number)?->value, PHP_EOL; // requirement_mismatch
```

[Belgian RRN](../reference/be.md#be-rrn-provenance), [BIS](../reference/be.md#be-bis-provenance) and the [Romanian CNP](../reference/ro.md#ro-cnp-provenance) list their possible dates in `birthDateCandidates()`. The comparison checks every date in the list. An empty list cannot establish the date. A BIS creation date has a different meaning. Never choose the first candidate by default.

A [Mexican CURP](../reference/mx.md#mx-curp-provenance) with a digit at position 17 has neither a definitive date nor a list. A date or age test alone returns `Unavailable`. Ask for independent evidence when you need a decision.

### Romanian CNP without a stated century

A CNP that starts with 7 or 8 belongs to a foreign resident and does not state the century of birth. The library supports births from 1900 up to the day of validation. This example compares two synthetic numbers on 15 June 2026.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\RO\Cnp\Cnp;
use Stdnum\Semantic\PersonalRequirements;

$at = new \DateTimeImmutable('2026-06-15 UTC');
$adult = new PersonalRequirements($at, minAge: 18);
$minor = new PersonalRequirements($at, maxAge: 17);
$likelyMinor = new PersonalRequirements($at, maxAge: 17, allowInferredBirthDate: true);

foreach (['7050611121013', '7150611121011'] as $text) {
    $number = Cnp::parse($text, now: $at);
    foreach ($number->birthDateCandidates() as $date) {
        echo $date->format('Y '); // 2005 1905, then 2015 1915
    }
    foreach ([$adult, $minor, $likelyMinor] as $check) {
        echo $check->failure($number)->value ?? 'accepted', ' ';
    }
    echo PHP_EOL;
}
// 2005 1905 accepted requirement_mismatch requirement_mismatch
// 2015 1915 requirement_unavailable requirement_unavailable accepted
```

When only one date is possible, such as 11 June 1985 for `7850611121014`, an exact `birthDate` is compared with that date.

`allowInferredBirthDate` lets the age limits use the date that the type itself prefers. The CNP is the only registered type that implements `Stdnum\Contract\InfersBirthDate`. It prefers the most recent possible date. If an application class returns `null` or a date outside its list, the comparison still uses all candidates.

- **The date is a guess.** It proves neither an age nor an identity. Use the option when a wrong century is acceptable, for example to choose a form for minors.
- **An exact date stays strict.** The option never confirms a `birthDate`. `encodedBirthDate()` and `CivilAge::years()` still return null.
- **Other types do not change.** The Belgian numbers and the CURP give the same result with and without the option.
- **A minimum age does not need it.** If the most recent date is old enough, every earlier date is too. Only the reason for a refusal differs.

An object keeps the dates that were possible on the day it was parsed. A framework rule parses the value again for each check. [Move from the old CNP rules](cnp-migration.md#a-cnp-that-starts-with-7-or-8)

When deploying or rolling back, rebuild policies from their settings. A serialized `PersonalRequirements` from v0.6.0 can fail to load in v0.5.1 even with a fixed date and the strict default. Drain queues that contain these objects or keep them separate by version. Clear shared policy caches or use versioned keys.

## Localize a comparison failure

For the [South African identity number](../reference/za.md#za-idnr-provenance), the six date digits omit the century. A known sex marker can still establish a mismatch. Branch on the typed outcome and pass its string value to the presenter.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\Localization\ValidationMessages;
use Stdnum\Semantic\EncodedSex;
use Stdnum\Semantic\PersonalRequirements;
use Stdnum\ZA\Idnr;

$at = new \DateTimeImmutable('2026-03-01 UTC');
$number = Idnr::fake(seed: 42, now: $at, sex: EncodedSex::Female);
$messages = new ValidationMessages('fr');
foreach ([EncodedSex::Female, EncodedSex::Male] as $expected) {
    $policy = new PersonalRequirements($at, minAge: 18, sex: $expected);
    $failure = $policy->failure($number);
    if ($failure !== null) {
        echo $messages->message($failure->value), PHP_EOL;
    }
}
// L’identifiant ne contient pas assez d’informations pour vérifier si la condition est remplie.
// L’identifiant ne respecte pas la condition requise.
```

Keep the input, expected fields and actual readings out of public errors. Protect the policy object itself, including framework metadata and serialized copies. [Application overrides](localization.md#application-overrides) · [Serialization and privacy](serialization.md)

## Generate an age-constrained fixture

A fixed day, seed and age window create a reproducible boundary test for the same package version. PESEL's native generator takes its own `Sex` enum. The shared policy uses `EncodedSex`.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Stdnum\PL\Pesel\Enum\Sex;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\Semantic\CivilAge;

$at = new \DateTimeImmutable('2026-03-01 UTC');
$fixture = Pesel::fake(sex: Sex::Female, minAge: 18, maxAge: 18, seed: 7, now: $at);
echo CivilAge::years($fixture, $at), PHP_EOL; // 18
echo $fixture->encodedSex()->name, PHP_EOL; // Female
```

Supplying an explicit birth date overrides age-based **generation** after validating the bounds. A **comparison** requires every requested condition to hold. Check the [13 generators with age bounds](generation.md#dates-and-type-specific-options) and [accepted sex arguments](generation.md#encoded-sex-options) before reusing this test with another type. Keep fixtures offline. They can coincide with issued numbers.

## Apply a requirement in a form

Both [Laravel's object rule](../integrations/laravel.md#personal-requirements-in-a-form-request) and [Symfony's generic constraint](../integrations/symfony.md#compare-encoded-fields) report a violation for either failure after structural validation. Set a presence rule for missing inputs. Leave out `at` for a check as of today and [rebuild Symfony metadata on upgrade and rollback](../integrations/symfony.md#cached-constraints). Persistence through [Doctrine](../integrations/doctrine.md#read-derived-fields-after-hydration) or Eloquent does not apply the comparison automatically.
