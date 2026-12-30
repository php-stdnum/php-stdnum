# Laravel

Install the package in a Laravel 12 or 13 application. Laravel discovers `Stdnum\Laravel\StdnumServiceProvider`, which adds the shared rule `stdnum` and the translated messages. Component-only applications need Illuminate Validation for rules, Database for Eloquent casts and HTTP for resources. [Compatibility and tested versions](../guide/compatibility.md)

If you use v0.5.1, review the [upgrade steps](../guide/compatibility.md#upgrading-from-v051) first, including [CNP migration](../guide/cnp-migration.md).

```sh
composer require "php-stdnum/php-stdnum:^0.6"
```

Each fragment lists the imports it needs. If you combine fragments in one file, import each class once.

[IBAN and EU VAT](#validate-an-iban-and-an-eu-vat-number) · [Romanian CNP and CUI/CIF](#form-requests-and-rules) · [Messages](#messages-and-reasons) · [CNP requirements](#romanian-cnp) · [Manual registration](#manual-registration) · [Eloquent](#eloquent-identifier-attributes) · [HTTP resources](#http-resources) · [Factories](#fakerphp-in-eloquent-factories) · [Personal requirements](#personal-requirements-in-a-form-request) · [Related fields](#compare-related-form-fields) · [Upgrade notes](#upgrade-notes)

<a id="validate-an-iban"></a>

## Validate an IBAN and an EU VAT number

Run this fragment in a Laravel route or command after application boot, with the imports at file scope. Use `global.iban` for the account and `eu.vat` for the supplier's VAT number with its country prefix. Both checks run offline. The second request changes the last digit of the synthetic IBAN.

```php
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Stdnum\Global\Iban;

$rules = [
    'iban' => ['required', 'string', 'stdnum:global.iban'],
    'european_vat' => ['required', 'string', 'stdnum:eu.vat'],
];
$messages = ['iban.stdnum' => 'Check the account number.'];

$good = ['iban' => 'ES07 0012 0345 0300 0006 7890', 'european_vat' => 'DE 135 792 460'];
$form = Validator::make($good, $rules, $messages);
if ($form->passes()) {
    $iban = Iban::parse($form->validated()['iban']);
    echo $iban->bankIdentifier(), PHP_EOL; // 0012
}

$input = $good;
$input['iban'] = 'ES07 0012 0345 0300 0006 7891';
$bad = Validator::make($input, $rules, $messages);
echo $bad->errors()->first('iban'), PHP_EOL;
// Check the account number.

App::setLocale('ro');
$localized = Validator::make($input, $rules, [], ['iban' => 'IBAN']);
echo $localized->errors()->first('iban'), PHP_EOL;
// Suma de control pentru câmpul IBAN este incorectă.
```

Use `$iban->compact()` for authorized string storage. The [IBAN check](../reference/banking-and-securities.md#global-iban-provenance) cannot confirm account ownership or whether the bank can receive a transfer. The last call omits the inline message and uses the [Romanian catalogue](#messages-and-reasons) with a trusted field label. [Read more IBAN components](../guide/components.md).

The `stdnum:eu.vat` rule leaves submitted text unchanged. This form requires a string, so after `$form->passes()` succeeds, use `Stdnum\EU\Vat::parse($form->validated()['european_vat'])` to get the object. An [Eloquent cast](#eloquent-identifier-attributes) for `eu.vat` can already supply it. If you also need to [check a supplier’s registration with VIES](../guide/online-verification.md#check-a-registration), [configure `php-stdnum/online` in Laravel](https://github.com/php-stdnum/online/blob/main/docs/guide/frameworks.md#laravel) and pass the object to the client’s `verify()` method.

For a feature test, submit both inputs to the route that applies these rules. On the second response check `$response->assertInvalid(['iban'])`. In Blade, use `@error('iban') {{ $message }} @enderror` to show the escaped error. Keep account numbers out of failure logs.

## Form Requests and rules

For a Romanian company’s CUI or a CIF field in the same numeric format, use `stdnum:ro.vat`. For a person's CNP, use `stdnum:ro.cnp` or the shared `IdentifierRule` as below. The Form Request checks each field independently. Collect only the fields you need.

```php
use Illuminate\Foundation\Http\FormRequest;
use Stdnum\Laravel\Rules\IdentifierRule;

final class CustomerRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'vat' => ['required', 'stdnum:ro.vat'],
            'personal_number' => ['nullable', IdentifierRule::for('ro.cnp')],
            'european_vat' => ['sometimes', 'stdnum:eu.vat'],
            'finnish_number' => ['nullable', IdentifierRule::for(
                'fi.hetu', options: ['allowArtificial' => true],
            )],
        ];
    }
}
```

For storage, `Stdnum\RO\Vat` strips an optional `RO` prefix while `Stdnum\EU\Vat` requires and keeps a country prefix. Neither check establishes company or VAT registration. [Romanian identifiers](../reference/ro.md#ro-cif-vat-provenance) · [Eloquent casts](#eloquent-identifier-attributes)

`stdnum:<selector>` takes one selector. Supply a trusted registry ID or exact registered class. IDs are ASCII, case-insensitive and bounded to 256 bytes. An FQCN accepts one optional leading namespace separator. The object rule accepts named native parser options and an optional `now` reference instant. Supply `now` only once. Unknown or mistyped options, positional arguments, callbacks and overriding `value` are configuration errors. [Selectors](../../IDENTIFIERS.md)

Laravel's `required`, `nullable` and `sometimes` rules determine presence. The package rule is non-implicit. It accepts strings or objects of the exact selected class, reparsing objects with the configured clock and options. Other inputs fail without coercion. Laravel's `string` rule excludes value objects. Validation leaves the submitted value unchanged.

## Messages and reasons

`IdentifierRule::for('ro.cnp')->failureCode($value)` yields null, the native reason token, `invalid_type` or `wrong_identifier_type`. Codes, including `input_too_large` and `unsupported_identifier_class`, are independent of locale. Package defaults omit submitted values and decoded data. Older Laravel versions can expand a wildcard key into an input placeholder over several replacement passes. When a colon-bearing field's display name contains `:input` in any case, `:ATTRIBUTE` or `:Attribute`, the package uses its translated neutral label. Other colons are allowed. Use trusted wildcard labels and keep the framework patched.

The provider loads the `stdnum` namespace from the package's `resources/lang`. In a stock application, set `APP_LOCALE=ro` and `APP_FALLBACK_LOCALE=en` in `.env` for Romanian with English fallback. The environment values take precedence over the defaults in `config/app.php`. Rebuild cached configuration after changing them. For a single request, select a locale with `App::setLocale('ro')` using `Illuminate\Support\Facades\App`. Choose one of the [76 catalogue codes](../development/translations.md#bundled-locales). Laravel controls fallback. Stock lookup does not infer `ro` from `ro_RO`. Configure the fallback explicitly. The [plain PHP script and region rules](../guide/localization.md#locale-lookup-order) are separate.

For a generic rule such as `stdnum:ro.cnp`, the package asks Laravel for `stdnum::validation.types.ro.cnp.invalid_checksum`, then `stdnum::validation.invalid_checksum`, then `stdnum::validation.invalid_identifier`. Each key gets Laravel's full locale fallback before the next key is tried. A type-specific fallback can therefore win over a general reason in the current locale.

There is no package tag for `vendor:publish`. Create the directories if needed. Put application overrides in `vendor/stdnum/<locale>/validation.php` under the application's language directory. For example, put this file in `lang/vendor/stdnum/ro/validation.php` to change the text for one CNP failure and for every age or sex requirement.

```php
<?php

return [
    'types' => ['ro' => ['cnp' => ['invalid_checksum' => 'Verificați cifra de control.']]],
    'requirement_mismatch' => 'Câmpul :attribute nu respectă condiția cerută.',
];
```

With locale `ro`, the rule `stdnum:ro.cnp` now displays “Verificați cifra de control.” for a checksum failure. Test from a fresh process so a cached catalogue cannot hide your change.

A single flat key `'types.ro.cnp.invalid_checksum'` also works. In a nested array give `ro` and `cnp` separate keys. Override just the entries you need. Check the language of `resource_label` and the messages together when using partial catalogues.

Laravel's inline, attribute and rule message overrides keep their usual precedence. Use the `IdentifierRule` class key for the object-rule message. Object rules and Resources use the container translator when available. String rules use the validator's translator. Each uses the same translation context for package text and the neutral label, with bundled English as a last resort. Laravel can expand application-defined `:input` placeholders and retains request data. Review custom text and logging separately. Avoid serializing validators or whole error bags. [Right-to-left display and escaping](../guide/localization.md#display-and-privacy)

<a id="dedicated-cnp-messages"></a>

## Romanian CNP

A CNP uses the same rules as every other identifier. The type has no rule or provider of its own.

| Requirement | Rule |
| --- | --- |
| A valid CNP | `stdnum:ro.cnp` |
| At least 18 | `IdentifierRule::for('ro.cnp', requirements: new PersonalRequirements(minAge: 18))` |
| At most 17 | `IdentifierRule::for('ro.cnp', requirements: new PersonalRequirements(maxAge: 17, allowInferredBirthDate: true))` |
| A sex or an exact birth date | `PersonalRequirements` with `sex` or `birthDate` |

A CNP that starts with 7 or 8 does not state the century of birth. By default, a requirement fails if its result depends on the century. The option `allowInferredBirthDate` uses the most recent possible date for the age limits. [Unknown century](../guide/personal-requirements.md#handle-an-ambiguous-century)

These rules only read the number. They cannot tell whether it was issued or belongs to the person who submits it. A NIF for a person without a CNP has its own selector, `stdnum:ro.nif`.

**The name `cnp` belongs to your application.** The package registers only the rule `stdnum`. `Validator::extend('cnp', …)` works in any provider and keeps its own parameters and message. [Example with the old tags](../guide/cnp-migration.md#keep-the-short-name-in-your-application)

<a id="manual-registration-and-existing-cnp-applications"></a>

## Manual registration

To select providers yourself, disable package discovery in the application's Composer manifest.

```json
{"extra":{"laravel":{"dont-discover":["php-stdnum/php-stdnum"]}}}
```

The [FakerPHP provider](fakerphp.md) always requires separate registration. Keep existing entries in `bootstrap/providers.php` and add the provider. Then run `php artisan package:discover` and start a fresh process.

```php
<?php

return [
    App\Providers\AppServiceProvider::class,
    // Keep other application providers here.
    Stdnum\Laravel\StdnumServiceProvider::class,
];
```

The provider adds `stdnum:<type>` and the translations. `IdentifierRule` works without it, but its messages then stay in English.

## Eloquent identifier attributes

**Check the parser policy before choosing a cast.** `IdentifierCast` takes only the selector, refuses any other argument and uses the native defaults and clock. Keep cast declarations static. Never interpolate request data or secrets. Extra arguments can appear in exception traces when PHP records arguments. Enable `zend.exception_ignore_args` and restrict access to traces. A rule’s options, reference day and personal requirements do not transfer to the cast. For example, the Form Request above accepts the synthetic artificial HETU `131052-900W`, but a `fi.hetu` cast rejects the write with `invalid_component`. If a value needs special options, implement the same policy for validation, storage and retrieval in your application.

Map a character column to the selected type with `IdentifierCast`. For example, a payment or invoicing model can retain the country prefix where its identifier contract includes it. These fragments belong in the model, a migration and application code respectively. The last part assumes an existing `$customer` and string columns for `vat` and `european_vat`.

```php
use Illuminate\Database\Eloquent\Model;
use Stdnum\Laravel\Casts\IdentifierCast;

final class Customer extends Model
{
    protected $fillable = ['personal_number', 'vat', 'european_vat'];
    protected $hidden = ['personal_number'];

    protected function casts(): array
    {
        return [
            'personal_number' => IdentifierCast::class . ':ro.cnp',
            'vat' => IdentifierCast::class . ':ro.vat',
            'european_vat' => IdentifierCast::class . ':eu.vat',
        ];
    }
}

// In a migration:
$table->string('personal_number', 128)->nullable();

$customer->vat = 'RO 111 111 10';
$customer->save();                     // Stores the string "11111110".
$customer->refresh()->vat;             // Stdnum\RO\Vat.
$customer->european_vat = 'DE135792460'; // EU VAT keeps its national prefix.
```

Writing a valid string or exact matching object stores `compact()` with leading zeros intact. Reading it restores that class. Null stays null in both directions. The database enforces required columns. Empty strings, invalid data and other PHP types fail. Errors carry `type`, `reason` and `direction` (`read`, `write` or `serialize`) on `IdentifierCastException`. Invalid stored text raises an error on read.

Reading existing formatted text leaves the column unchanged. Explicit reassignment writes canonical text. Reassigning an equivalent value to canonical storage stays clean. Converting a legacy spelling to canonical text may mark the attribute dirty. Bulk writes and raw queries can bypass casts and model events. Validate and canonicalize those values at the write boundary. An application migration must handle legacy integer columns, where leading zeros may already be lost.

Every read of the attribute creates a new value object. To compare two values, compare `compact()`. Some types, such as CNP, also keep the time they were parsed. Two objects with the same canonical text can compare unequal with `==` if those times differ.

Casts read, write and serialize canonical text for every registered type, including payment card and passport numbers. Applications choose whether to persist a value and supply any required encryption or tokenization. Control exposure through model `hidden`/`visible`, response fields, mass assignment and application logging. A masked resource cannot redact a raw model included alongside it.

## HTTP resources

Use these alternatives in an endpoint that already holds an identifier. A single item or collection defaults to canonical text. Select masking explicitly for display.

```php
use Stdnum\Laravel\Resources\IdentifierResource;

return IdentifierResource::masked($vat);
// {"data":{"type":"ro.vat","value":"...native masked text..."}}

return IdentifierResource::canonical($vat, metadata: ['iso', 'name']);
// data.value is canonical; data.metadata contains only iso and name.

return IdentifierResource::collection($identifiers);
// Each member uses canonical text, including keyed collections.
```

Each envelope contains `type`, `value` and optional requested `metadata`. Root resources use Laravel's `data` wrapper. Nested resources keep the envelope. `wrap()` and `withoutWrapping()` apply independently of the application's base resource. Collections preserve keys where supported and retain pagination metadata. Pass a representation as the second argument for every member, for example `IdentifierResource::collection($identifiers, 'masked')`.

`masked(null)` and `canonical(null)` return null for nullable fields. For a literal JSON null at the root, use `response('null', 200, ['Content-Type' => 'application/json'])`. Choose `native($identifier, $format)` for an explicit native format or `fromString($type, $value, …)` to parse a typed string first. Invalid data raises `IdentifierResourceException` with a safe reason and type. Invalid setup raises `IdentifierResourceConfigurationException`. Resource errors use the same type and reason lookup with the localized `resource_label` for `:attribute` and a bundled English fallback. The resource retains presented text only. For a scalar inside an existing resource, use `Stdnum\Integration\IdentifierPresenter`. The `fromString()` factory accepts `representation` (default `canonical`), a `metadata` list, named parser `options` and an optional `now` instant after the type and value. [Representations, metadata and disclosure](../guide/serialization.md)

## FakerPHP in Eloquent factories

In a Laravel test, register the provider in `setUp()` after `parent::setUp()`, before the first factory call. A development seeder can register it in `run()`. Place the imports at file scope. Keep this registration out of unconditional application boot. With `composer install --no-dev`, the FakerPHP classes may be absent and resolving the generator can break even package discovery. [FakerPHP installation and options](fakerphp.md)

```php
use Faker\Generator;
use Stdnum\FakerPHP\IdentifierProvider;

app(Generator::class)->addProvider(new IdentifierProvider());
```

In your factory’s `definition()` method, return the native object for an attribute configured with the corresponding cast.

```php
return ['ship_number' => $this->faker->stdnumIdentifier('global.imo')];
```

Factories use the container's `Faker\Generator` binding. The helpers `fake()` and `fake($locale)` resolve generators keyed by locale. In a test or seeder, register the provider on each helper instance you use.

```php
use Stdnum\FakerPHP\IdentifierProvider;

fake()->addProvider(new IdentifierProvider());
fake('ro_RO')->addProvider(new IdentifierProvider());
$ship = fake('ro_RO')->stdnumIdentifier('global.imo');
```

## Personal requirements in a Form Request

Pass an immutable [personal requirements object](../guide/personal-requirements.md) to the generic rule. For example, a Form Request can return these rules from `rules()`. Put both imports at file scope.

```php
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\Semantic\PersonalRequirements;

$day = new \DateTimeImmutable('2026-03-01 UTC');

return [
    'personal_code' => [
        'required',
        IdentifierRule::for(
            'pl.pesel',
            now: $day,
            requirements: new PersonalRequirements(
                $day, minAge: 18, maxAge: 30,
            ),
        ),
    ],
];
```

The fixed day makes this example reproducible. For an age check as of today, leave out both dates. `new PersonalRequirements(minAge: 18)` compares with the current day in UTC on every validation. For another time zone, or a clock frozen with `travelTo()`, pass `now: now('Europe/Warsaw')->toImmutable()` to `IdentifierRule::for()` and leave out `at` so parsing and comparison use the same local day.

A PESEL encoding a birth date of 2 March 2008 fails this rule on 1 March 2026. A birth date of 1 March 2008 meets the lower bound.

The comparison day controls civil age. Parsing and revalidating an object use the native validation clock. For deterministic parsing, supply `now` once, either as an adapter argument or as a supported native option. The two dates can differ. Laravel can pass null to the rule and report `invalid_type`. Use `nullable` for optional nulls and `required` for presence. Empty strings can skip a non-implicit rule. Request middleware may convert them to null.
After parsing, `failureCode()` can return `requirement_mismatch` or `requirement_unavailable`. Both fail the field. The default messages put `:attribute` and a dash before the sentence. Arabic, Dhivehi, Persian, Hebrew, Pashto and Urdu put the label in parentheses after the sentence to preserve right-to-left paragraph direction in automatic mode. Set a trusted display name for wildcard fields. The package uses the localized identifier label if a wildcard key could inject `:input`.
Laravel follows its configured fallback locales. For example, an application requesting `ar_SA` with English fallback can display English even though the package includes `ar`. Select a bundled locale or configure the intended fallback explicitly. Check punctuation and isolate mixed-direction labels in the rendered view. Never show a submitted wildcard key as a label.

Override `stdnum::validation.types.pl.pesel.requirement_mismatch` or its generic equivalent through the usual application catalogue.
The string rule, the Eloquent cast and the resource take no personal requirements. Request derived data explicitly on the object.

## Compare related form fields

After the individual fields pass validation, compare typed values in a form request's `after()` callback. For example, take the [company from the submitted establishment](../guide/relationships.md#compare-imported-fields). Add an application message to the company field only on a known mismatch. A nullable projection can also signal that the comparison is unavailable. Decide how to handle that separately. With an Eloquent cast for `ca.gst_hst`, calling `$record->identifier->toBusinessNumber()` on a non-null account leaves the stored program account and the model's dirty state unchanged.

## Upgrade notes

Check the [tested combinations](../guide/compatibility.md#application-profiles) when upgrading. On PHP 8.6, the [application tests](../development/testing.md#framework-hosts) exercise Laravel 13. Laravel 12 supports PHP through 8.5. Laravel 11 is outside the release test matrix. Laravel 11.0.0, 11.34.2 or 12.0.0 with Symfony Console 7.4.23 can fail during the framework's own discovery step.

**Romanian CNP.** Version 0.6.0 removed the rule `cnp`, `CnpRule`, `CnpServiceProvider` and the 19 `cnp_` translation keys. [Move CNP checks to the shared rules](../guide/cnp-migration.md) and [update direct lookups and overrides](../guide/cnp-migration.md#move-the-messages).
