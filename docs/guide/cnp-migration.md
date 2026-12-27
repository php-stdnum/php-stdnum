# Move a CNP check to the shared rules

Version 0.6.0 has one Laravel service provider and one Symfony bundle for all identifiers. It removes the integrations that served only the Romanian CNP. Code that uses the number itself can stay. `Stdnum\RO\Cnp\Cnp`, its enums, its generator and its [functions](../reference/api.md#legacy-romanian-cnp-functions) need no change. Existing calls give the same results, except for the mask and the output of `print_r()` and `var_dump()`, which now hide every digit. [What a mask shows](serialization.md#what-a-mask-shows)

| v0.5.1 | v0.6.0 |
| --- | --- |
| Laravel rule `cnp` | `stdnum:ro.cnp`, or `IdentifierRule` for an age or a sex |
| `Stdnum\RO\Cnp\Laravel\CnpRule` | `Stdnum\Laravel\Rules\IdentifierRule` |
| `Stdnum\RO\Cnp\Laravel\CnpServiceProvider` | `Stdnum\Laravel\StdnumServiceProvider` |
| `Stdnum\RO\Cnp\Symfony\CnpConstraint` | `Stdnum\Symfony\Validator\Identifier` |
| `Stdnum\RO\Cnp\Symfony\StdnumRoCnpBundle` | `Stdnum\Symfony\StdnumBundle` |

[Find the old names](#find-the-old-names) · [Laravel](#laravel) · [Symfony](#symfony) · [Unknown century](#a-cnp-that-starts-with-7-or-8) · [What fails without an error](#what-fails-without-an-error) · [Update and roll back](#update-and-roll-back)

## Find the old names

Run these commands in the root folder of the application. Add other folders that contain code, such as `modules`.

```sh
grep -rnE "CnpRule|CnpServiceProvider|CnpConstraint|StdnumRoCnpBundle|stdnum_ro_cnp|cnp_(rule|string|summary|invalid|male|female|min_age|max_age|requirement)|:requirement|failureMessage" app bootstrap config database lang resources routes src templates tests translations 2>/dev/null
grep -rniE "['\"|.][[:space:]]*cnp[[:space:]]*['\"|:]" app config database lang resources routes src tests 2>/dev/null
```

The first command can also find `stdnum_ro_cnp` as the [Doctrine type](../integrations/doctrine.md#register-types-and-map-a-column) of a column. That name stays. Only the configuration of the old Symfony bundle, which has the same name, goes away.

Laravel trims rule names. The second command covers pipe strings such as `'required| cnp:adult'`, arrays such as `['required', ' cnp :female']` and message keys such as `number.cnp`. Fields called `cnp` and the new name `ro.cnp` can stay.

Check how the application builds rules and translation keys from settings, variables and conditional expressions. A text search can miss these. Inspect extensions registered by your application and its dependencies. A local `cnp` rule can now handle an old form and ignore its tags. Test each form with a bad checksum and with a valid number outside its age or sex requirements.

This command finds the old codes, parameters and texts of `CnpConstraint`. Nothing reports them when the application runs. Names of your own, such as `'max_age'`, can stay.

```sh
grep -rnE "valid CNP:|CNP must encode|invalid_gender_match|expected_gender|['\" ](min|max)_age['\" ]" app assets bin config lang resources routes src templates tests translations 2>/dev/null
```

## Laravel

### Replace the rule

| Before | After |
| --- | --- |
| `'cnp'`, `'cnp:no-nif'`, `'cnp:allow-nif'` | `'stdnum:ro.cnp'` |
| `'cnp:adult'` | `IdentifierRule::for('ro.cnp', requirements: new PersonalRequirements(minAge: 18))` |
| `'cnp:minor'` | `IdentifierRule::for('ro.cnp', requirements: new PersonalRequirements(maxAge: 17, allowInferredBirthDate: true))` |
| `'cnp:female'` | `IdentifierRule::for('ro.cnp', requirements: new PersonalRequirements(sex: EncodedSex::Female))` |
| `'cnp:adult,male'` | `IdentifierRule::for('ro.cnp', requirements: new PersonalRequirements(minAge: 18, sex: EncodedSex::Male))` |
| `new CnpRule(minAge: 21, now: $day)` | `IdentifierRule::for('ro.cnp', now: $day, requirements: new PersonalRequirements(minAge: 21))` |

Use `EncodedSex::Male` or `EncodedSex::Female` for the corresponding tag. The string rule takes only the selector. Adding `,adult` or `,female` to `stdnum:ro.cnp` is a configuration error. The tags `no-nif` and `allow-nif` never had an effect. A NIF has its own selector, `stdnum:ro.nif`.

```php
use Illuminate\Foundation\Http\FormRequest;
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\Semantic\PersonalRequirements;

final class CustomerRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Before: ['required', 'cnp:adult']
            'number' => ['required', IdentifierRule::for(
                'ro.cnp', requirements: new PersonalRequirements(minAge: 18),
            )],
        ];
    }
}
```

For the same CNP text on the same validation day, the rule above gives the same pass or fail result as the package's `cnp:adult`. Both use UTC by default. A minimum age holds for all possible dates if it holds for the most recent one. For a maximum age or an interval, [the results can differ](#a-cnp-that-starts-with-7-or-8).

For a local day, supply `now` once per request inside `rules()` and leave out `at`.

```php
IdentifierRule::for(
    'ro.cnp',
    now: now('Europe/Bucharest')->toImmutable(),
    requirements: new PersonalRequirements(minAge: 18),
);
```

This sets the day for both parsing and comparison. Passing only `at` changes the comparison day. Near midnight the UTC parser can still see yesterday and miss a possible birth date, changing an adult check. Use a separate `at` only for an intentionally different assessment day. A worker that retains an explicit day keeps using it.

- **A `Cnp` object is accepted.** The old rules refused every value that was not a string. The new rule parses its canonical text again. Add Laravel's `string` rule if the field must be text and `required` for presence. Laravel can skip non-implicit rules on empty or whitespace-only input.
- **Limits in the wrong order throw an exception.** `minAge: 30, maxAge: 20` and the tags `adult,minor` refused every number before.
- **`IdentifierRule` is an object.** It cannot stand in a constant, in the default value of a property or in a cached configuration file. Use the [short name](#keep-the-short-name-in-your-application) there. PHP cannot serialize the object, so a queued job must create it in `handle()`.
- **The rule object returns codes.** `failureCode($value)` returns `null` on success. A bad check digit gives `invalid_checksum` where `CnpRule::failure()` gave `invalid`. A known age or sex mismatch gives `requirement_mismatch`. If one reading meets the minimum age and another fails it, the new rule gives `requirement_unavailable` where the old one gave `min_age`. Use the framework for translated messages.

### Remove the provider

Laravel discovers `StdnumServiceProvider`. If your application lists its providers in `bootstrap/providers.php` or `config/app.php`, replace the old line.

```diff
-    Stdnum\RO\Cnp\Laravel\CnpServiceProvider::class,
+    Stdnum\Laravel\StdnumServiceProvider::class,
```

Without either provider, `IdentifierRule` still validates and its messages stay in English. The string rule `stdnum:` needs the provider.

### Move the messages

The old string rule summarized the requirements for an invalid CNP. `CnpRule` had a sentence for each limit. The new rules name the reason, such as “The id has an invalid checksum.” for a field called `id` in English.

| Before | After |
| --- | --- |
| `'number.cnp'`, `'number.'.CnpRule::class` | `'number.stdnum'` for the string rule, `'number.'.IdentifierRule::class` for the object |
| `validation.custom.number.cnp` | `validation.custom.number.stdnum` for the string rule. Laravel does not read this key for an object, so write an inline message for it. |
| `validation.cnp` in `lang/<locale>/validation.php` | One text for each [reason](../reference/api.md#typed-reasons), such as `types.ro.cnp.invalid_checksum`, in `lang/vendor/stdnum/<locale>/validation.php` |
| `cnp_summary`, `cnp_min_age` and the other `cnp_` keys in the same vendor file | `types.ro.cnp.requirement_mismatch`, `types.ro.cnp.requirement_unavailable` and `types.ro.cnp.invalid_checksum` |
| `CnpServiceProvider::MESSAGE` and `:requirement` | Write the condition in your own text |

```php
<?php

// lang/vendor/stdnum/ro/validation.php
return [
    'types' => ['ro' => ['cnp' => [
        'requirement_mismatch' => 'CNP-ul nu îndeplinește cerința.',
        'requirement_unavailable' => 'Datele din CNP nu permit verificarea cerinței.',
    ]]],
];
```

If your application has the folder `resources/lang`, put the file there. Laravel then does not read `lang`.

The text of `requirement_mismatch` appears for every age and sex check of a CNP. If your forms have different limits, write a neutral sentence there and name the condition in each form. With `bail`, the second rule runs only after the first succeeds.

```php
// In rules():
'number' => ['bail', 'required', 'stdnum:ro.cnp', IdentifierRule::for(
    'ro.cnp', requirements: new PersonalRequirements(minAge: 18),
)],

// In messages():
'number.stdnum' => 'Enter a valid CNP.',
'number.'.IdentifierRule::class => 'You must be at least 18.',
```

This separates an invalid number from an age check. Two `IdentifierRule` objects on the same field share one inline key, so an age check and a sex check would use the same text. Use a neutral message or report the conditions separately in your application.

Version 0.6.0 removes 19 keys from the Laravel translation group `stdnum::validation`. Check for `cnp_string`, `cnp_invalid`, `cnp_male`, `cnp_female`, `cnp_min_age`, `cnp_max_age`, `cnp_summary` and the twelve combinations of `cnp_requirement_{any,male,female}_{none,min,max,both}`.

- **Overrides.** A translation left under an old key has no effect on the shared rules. Move it to a reason key or write an inline message as shown above.
- **Direct calls.** Laravel normally returns the key itself for `__('stdnum::validation.cnp_summary')` unless your application supplies a translation in the requested or fallback locale. Move standalone text to an application key. If you read the PHP catalogue directly, the array entry is gone too.

All four dotted CNP IDs in [plain PHP](localization.md#display-a-typed-reason) remain available, including `cnp.min_age`. Symfony keeps its existing translation keys.

### Keep the short name in your application

The name `cnp` is free. If many forms use it, define it once in the `boot()` method of `AppServiceProvider`. The order of the providers no longer matters.

```php
use Illuminate\Support\Facades\Validator;
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\Semantic\PersonalRequirements;

Validator::extend('cnp', function (string $attribute, mixed $value, array $tags): bool {
    $requirements = match ($tags) {
        [] => null,
        ['adult'] => new PersonalRequirements(minAge: 18),
        ['minor'] => new PersonalRequirements(maxAge: 17, allowInferredBirthDate: true),
    };

    return IdentifierRule::for('ro.cnp', requirements: $requirements)->failureCode($value) === null;
}, 'The :attribute is not an accepted CNP.');
```

A tag that the `match` does not list throws an error. Keep it that way, because an ignored tag accepts more than the form asks for.

## Symfony

### Replace the constraint

```diff
-use Stdnum\RO\Cnp\Enum\Gender;
-use Stdnum\RO\Cnp\Symfony\CnpConstraint;
+use Stdnum\Semantic\EncodedSex;
+use Stdnum\Semantic\PersonalRequirements;
+use Stdnum\Symfony\Validator\Identifier;

-    #[CnpConstraint]
+    #[Identifier('ro.cnp')]
     public ?string $number;

-    #[CnpConstraint(minAge: 18, gender: Gender::Female)]
+    #[Identifier('ro.cnp', requirements: new PersonalRequirements(minAge: 18, sex: EncodedSex::Female))]
     public ?string $applicant;
```

For `maxAge`, add `allowInferredBirthDate: true` to keep the old result. Keep `now` on the constraint, as in `new Identifier('ro.cnp', now: $day, requirements: new PersonalRequirements(minAge: 21))`. The age limit uses the same day. Without `now` and `at`, every validation compares with its own day in UTC, also when Symfony caches the attribute.

In YAML and XML, replace the class and name the type.

```yaml
App\Dto\Customer:
    properties:
        number:
            - Stdnum\Symfony\Validator\Identifier: { type: ro.cnp }
        applicant:
            - App\Validator\AdultCnp: ~
```

A mapping file cannot create `PersonalRequirements`. Put the age limit in a small constraint of your own and name that class.

```php
<?php

namespace App\Validator;

use Stdnum\Semantic\PersonalRequirements;
use Stdnum\Symfony\Validator\Identifier;
use Symfony\Component\Validator\Constraints\Compound;

#[\Attribute]
final class AdultCnp extends Compound
{
    protected function getConstraints(array $options): array
    {
        return [new Identifier('ro.cnp', requirements: new PersonalRequirements(minAge: 18))];
    }
}
```

The package keeps `CnpConstraint` as a migration guard in v0.6.x. Its constructor throws a `LogicException` naming the replacement. PHP reflection can list an attribute even when its class is missing. Symfony filters for subclasses of `Constraint`, so without the guard the CNP check could silently disappear. Other constraints on the field still apply.

Symfony can read a class's metadata for the first time during validation. Container compilation alone cannot find every old attribute. A cache hit can bypass construction entirely, reuse an obsolete mapping or fail because a validator is missing. Check the actual DTOs and forms with fresh metadata.

### Replace the bundle

Change the line in `config/bundles.php` and delete `config/packages/stdnum_ro_cnp.yaml` if you have it.

```diff
-    Stdnum\RO\Cnp\Symfony\StdnumRoCnpBundle::class => ['all' => true],
+    Stdnum\Symfony\StdnumBundle::class => ['all' => true],
```

`StdnumBundle` also registers its form field when Symfony Form is installed. [Bundle settings](../integrations/symfony.md#bundle-registration)

### Move the codes and messages

| `CnpConstraint` | `Identifier` |
| --- | --- |
| Codes of the number, such as `invalid_checksum` | The same codes |
| `invalid_gender_match`, `min_age`, `max_age` | `requirement_mismatch` or `requirement_unavailable` |
| `invalid_type` for a `Cnp` object | Accepted |
| `message`, `genderMessage`, `minAgeMessage`, `maxAgeMessage` | `message`, one text for every failure of this constraint |
| Parameters `{{ reason }}`, `{{ expected_gender }}`, `{{ min_age }}`, `{{ max_age }}` | None. Write the condition in your own text. |
| Translation keys such as `The value is not a valid CNP: {{ reason }}.` | `stdnum.types.ro.cnp.<code>` in the `validators` domain |
| The domain set in `framework.validation.translation_domain` | Always `validators` |

To show one text for a malformed number and another for the age, use two constraints in [`Sequentially`](https://symfony.com/doc/current/reference/constraints/Sequentially.html). The second runs only after the first succeeds. For a separate sex message, add a third `Identifier` with its own `message` and only a `sex` requirement. Add `NotBlank` for presence because `Identifier` skips null and the empty string.

```php
use Stdnum\Semantic\PersonalRequirements;
use Stdnum\Symfony\Validator\Identifier;
use Symfony\Component\Validator\Constraints\Sequentially;

#[Sequentially([
    new Identifier('ro.cnp', message: 'Enter a valid CNP.'),
    new Identifier('ro.cnp', message: 'You must be at least 18.', requirements: new PersonalRequirements(minAge: 18)),
])]
public ?string $applicant;
```

## A CNP that starts with 7 or 8

Such a number belongs to a foreign resident and does not state the century of birth. The old rules assumed the most recent possible date. The shared rules compare every possible date by default and refuse the number if the answer depends on the century. With `allowInferredBirthDate: true` they use the same date as the old rules.

On 15 June 2026:

| Number starts with | Possible births | At least 18 | At most 17 | At most 17, inferred |
| --- | --- | --- | --- | --- |
| `7850611` | 1985 | Accepted | Refused | Refused |
| `7050611` | 2005 or 1905 | Accepted | Refused | Refused |
| `7150611` | 2015 or 1915 | Refused | Refused, `requirement_unavailable` | Accepted |

With one shared day, inference can change the failure code for a minimum age. A maximum age or a range can also change the verdict. Use `allowInferredBirthDate: true` only if you accept the old assumption. [How a comparison treats several dates](personal-requirements.md#handle-an-ambiguous-century)

An inferred date proves neither age nor identity. An exact `birthDate` always checks the full list, even alongside an age limit with inference enabled.

## What fails without an error

| Left in the application | What happens on v0.6.0 |
| --- | --- |
| `cnp` as a string rule | `BadMethodCallException` for the first nonempty value. Laravel skips the rule for an empty or missing optional field, so a test needs a value. |
| `cnp`, when your application or another package defines its own rule `cnp` | **The local rule runs.** Version 0.5.1 could replace that rule. It may now ignore `adult` or the check digit. |
| `CnpRule`, `StdnumRoCnpBundle`, or `CnpServiceProvider` in `config/app.php` | PHP reports a missing class. |
| `CnpServiceProvider` in `bootstrap/providers.php` | **No error.** Laravel skips the line. |
| Code that looks for `Cnp` or `CnpRule::class` in `$validator->failed()` | **No error.** The names are now `Stdnum` and `IdentifierRule::class`. |
| `CnpConstraint` in an attribute, in PHP, YAML or XML | `LogicException` when Symfony constructs it from fresh metadata |
| An override for the old CNP rule | **No error.** The shared rules ignore it. |
| A [direct lookup](#move-the-messages) of a removed Laravel translation | Laravel can display the key itself. |
| `:requirement`, `{{ reason }}` or another old parameter in your own text | **No error.** It appears in the message. |
| Code that compares `min_age`, `max_age` or `invalid_gender_match` | **No error.** The branch never runs. |
| `class_exists()` or `instanceof` with a removed class | **No error.** The condition is false. |
| An attribute such as `#[Identifier]` with a missing import | If it resolves to an unknown class, Symfony’s attribute filter skips the check. |

After the update, submit synthetic values to each form that asks for a CNP. A valid number must pass. A wrong last digit and an age or a sex outside the limit must fail with a message, not with an error page. For a maximum age, also try a child whose number starts with `7`.

In Symfony, also run `php bin/console debug:validator src`. Check each mapped class for `Identifier` or your own constraint, including classes in packages outside `src`. Loading `CnpConstraint` from fresh metadata stops the command. Test form constraints separately.

## Update and roll back

Before either change, drain jobs that contain serialized policies or route them to workers of the same version. Separate queues and policy caches by version if both versions run at once. Even a strict `PersonalRequirements` with a fixed date serialized by v0.6.0 can fail to load on v0.5.1. Store the settings and reconstruct the policy in the receiving process.

1. On v0.5.1, replace the plain checks with `stdnum:ro.cnp` or `Identifier('ro.cnp')`. Both exist there. If your Laravel application lists its providers, first add `Stdnum\Laravel\StdnumServiceProvider::class` next to the old line. In Symfony, also [replace the bundle](#replace-the-bundle) in this step. `StdnumBundle` of v0.5.1 runs `CnpConstraint` too. With the old line, a `cache:clear` that Composer starts during the update fails. Release this step on its own if you want a smaller change.
2. Update the package to v0.6.0 and replace the checks with an age or a sex in the same commit. Requirements without `at` and the option `allowInferredBirthDate` need v0.6.0.
3. Clear the caches.
   - **Laravel:** first delete the PHP files in `bootstrap/cache`. They can still name the old provider, and then `php artisan` cannot start. If your deployment builds them again, do that now, for example with `php artisan optimize`. Otherwise Laravel builds the provider list itself.
   - **Symfony:** delete the folder `var/cache` before you run `composer install` on a server. Symfony 8.1 reads its list of bundles from this folder and cannot start with the old one, not even for the `cache:clear` that Composer starts. Then run `php bin/console cache:clear` and clear the [validator pool](../integrations/symfony.md#cached-constraints).
4. Restart the workers and run the checks above.

To roll back, restore the application, `composer.json` and `composer.lock` together. Remove stale application caches before Composer runs application scripts. Run `composer install`, rebuild the caches and policies, restart workers and repeat the form checks. Stored CNP text and database columns need no conversion. Do not rely on native PHP serialization across versions.
