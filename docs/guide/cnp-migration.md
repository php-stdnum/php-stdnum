# Move a CNP check to the shared rules

Version 0.6.0 has one Laravel service provider for all identifiers. It removes the one that served only the Romanian CNP. Code that uses the number itself can stay. `Stdnum\RO\Cnp\Cnp`, its enums, its generator and its [functions](../reference/api.md#legacy-romanian-cnp-functions) need no change. Existing calls give the same results, except for the mask and the output of `print_r()` and `var_dump()`, which now hide every digit. [What a mask shows](serialization.md#what-a-mask-shows)

| v0.5.1 | v0.6.0 |
| --- | --- |
| Laravel rule `cnp` | `stdnum:ro.cnp`, or `IdentifierRule` for an age or a sex |
| `Stdnum\RO\Cnp\Laravel\CnpRule` | `Stdnum\Laravel\Rules\IdentifierRule` |
| `Stdnum\RO\Cnp\Laravel\CnpServiceProvider` | `Stdnum\Laravel\StdnumServiceProvider` |

[Find the old names](#find-the-old-names) · [Laravel](#laravel) · [Unknown century](#a-cnp-that-starts-with-7-or-8) · [What fails without an error](#what-fails-without-an-error) · [Update and roll back](#update-and-roll-back)

## Find the old names

Run these commands in the root folder of the application. Add other folders that contain code, such as `modules`.

```sh
grep -rnE "CnpRule|CnpServiceProvider|cnp_(rule|string|summary|invalid|male|female|min_age|max_age|requirement)|:requirement|failureMessage" app bootstrap config database lang resources routes src templates tests translations 2>/dev/null
grep -rniE "['\"|.][[:space:]]*cnp[[:space:]]*['\"|:]" app config database lang resources routes src tests 2>/dev/null
```

Laravel trims rule names. The second command covers pipe strings such as `'required| cnp:adult'`, arrays such as `['required', ' cnp :female']` and message keys such as `number.cnp`. Fields called `cnp` and the new name `ro.cnp` can stay.

Check how the application builds rules from settings, variables and conditional expressions. A text search can miss these. Inspect extensions registered by your application and its dependencies. A local `cnp` rule can now handle an old form and ignore its tags. Test each form with a bad checksum and with a valid number outside its age or sex requirements.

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

This separates an invalid number from an age check. Two `IdentifierRule` objects on the same field share one inline key, so an age check and a sex check would use the same text. Use a neutral message or report the conditions separately in your application. The bundled catalogues keep the `cnp_` keys, but the shared rules do not read them.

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
| `CnpRule`, or `CnpServiceProvider` in `config/app.php` | PHP reports a missing class. |
| `CnpServiceProvider` in `bootstrap/providers.php` | **No error.** Laravel skips the line. |
| Code that looks for `Cnp` or `CnpRule::class` in `$validator->failed()` | **No error.** The names are now `Stdnum` and `IdentifierRule::class`. |
| A message or translation under an old key | **No error.** The default text appears. |
| `:requirement` in your own text | **No error.** The word appears in the message. |
| `class_exists()` or `instanceof` with a removed class | **No error.** The condition is false. |

After the update, submit synthetic values to each form that asks for a CNP. A valid number must pass. A wrong last digit and an age or a sex outside the limit must fail with a message, not with an error page. For a maximum age, also try a child whose number starts with `7`.

## Update and roll back

Before either change, drain jobs that contain serialized policies or route them to workers of the same version. Separate queues and policy caches by version if both versions run at once. Even a strict `PersonalRequirements` with a fixed date serialized by v0.6.0 can fail to load on v0.5.1. Store the settings and reconstruct the policy in the receiving process.

1. On v0.5.1, replace the plain checks with `stdnum:ro.cnp`. The rule exists there. If your application lists its providers, first add `Stdnum\Laravel\StdnumServiceProvider::class` next to the old line. Release this step on its own if you want a smaller change.
2. Update the package to v0.6.0 and replace the checks with an age or a sex in the same commit. Requirements without `at` and the option `allowInferredBirthDate` need v0.6.0.
3. Clear the caches. First delete the PHP files in `bootstrap/cache`. They can still name the old provider, and then `php artisan` cannot start. If your deployment builds them again, do that now, for example with `php artisan optimize`. Otherwise Laravel builds the provider list itself.
4. Restart the workers and run the checks above.

To roll back, restore the application, `composer.json` and `composer.lock` together. Remove stale application caches before Composer runs application scripts. Run `composer install`, rebuild the caches and policies, restart workers and repeat the form checks. Stored CNP text and database columns need no conversion. Do not rely on native PHP serialization across versions.
