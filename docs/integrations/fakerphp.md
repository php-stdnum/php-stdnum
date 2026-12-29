# FakerPHP

php-stdnum supplies an optional provider for [FakerPHP](https://fakerphp.org/). Register it explicitly on each generator that needs identifier fixtures. A canonical selector such as `global.isbn10` picks the same class as the native PHP call. If all you need is a standalone fixture, call the native generator directly. [Native generation](../guide/generation.md)

[Registration](#install-and-register) · [Generators](#select-a-generator) · [Tax fixtures](#generate-reproducible-tax-numbers-for-several-countries) · [Precedence and privacy](#provider-precedence-and-privacy) · [Personal fixtures](#constrain-a-factorys-personal-identifier) · [Related fixtures](#produce-related-fixtures)

## Install and register

After [installing php-stdnum](../guide/compatibility.md), add FakerPHP as a development dependency. Versions 1.24.0 and 1.24.1 are tested.

```sh
composer require --dev "fakerphp/faker:^1.24"
```

Save this as `fixture.php` in the project root and run `php fixture.php`. In a test suite put the registration in the setup method or factory that creates your generator. A development seeder can register it before creating records. Avoid loading FakerPHP during normal application boot when production installs omit development packages.

```php
<?php
require __DIR__.'/vendor/autoload.php';

use Faker\Factory;
use Stdnum\FakerPHP\IdentifierProvider;
use Stdnum\Global\Imo;

$now = new \DateTimeImmutable('2026-06-15T00:00:00Z');
$native = Imo::fake(seed: 42, now: $now);

$faker = Factory::create('en_US');
$faker->addProvider(new IdentifierProvider());
$shipNumber = $faker->stdnumIdentifier('global.imo', seed: 42, now: $now);
var_dump($shipNumber->compact() === $native->compact()); // bool(true)
```

## Select a generator

`stdnumIdentifier($selector, ?int $seed = null, ?DateTimeImmutable $now = null)` returns a native `Fakeable` object. Choose one of the 594 native generators by its exact canonical selector from the [identifier catalogue](https://php-stdnum.org/identifiers.html). The other 12 types support validation without generation. Requesting one, such as `ch.ahv`, throws an `InvalidArgumentException` that names the type. Unknown IDs, case variants, class names and non-string selectors throw an `InvalidArgumentException` that never repeats the selector. Both refusals come before a random draw. Native generation errors propagate. For a type-specific option, call the native method directly. For instance, the `eu.vat` formatter uses the native German default. [Selector inventory](../../IDENTIFIERS.md) · [Generation domains](../reference/faker-quality.md#registered-generation-domains)

An explicit seed preserves PHP's global MT state. Omitting it, or passing null, consumes one global draw per successful call, even for a fixed-value generator. FakerPHP's `seed()` affects that same stream. Pass a fixed `now` for date-dependent fixtures. FakerPHP locale selection has no effect on the chosen identifier type.

## Generate reproducible tax numbers for several countries

For a supplier factory, choose a national VAT selector for each country. This fragment runs after Composer autoloading. It generates synthetic German, French and Romanian numbers and converts each to its prefixed EU form.

```php
use Faker\Factory;
use Stdnum\EU\Vat;
use Stdnum\FakerPHP\IdentifierProvider;

$faker = Factory::create();
$faker->addProvider(new IdentifierProvider());
$day = new \DateTimeImmutable('2026-06-15 UTC');
$fixtures = [];

foreach (['de.vat', 'fr.vat', 'ro.vat'] as $selector) {
    $national = $faker->stdnumIdentifier($selector, seed: 42, now: $day);
    $fixtures[$selector] = Vat::fromNational($national, now: $day)->compact();
}
```

Each value in `$fixtures` passes the offline `eu.vat` check. To [reproduce the same values](../guide/generation.md#reproduce-a-failed-fixture), keep the php-stdnum version, selector, seed and reference day fixed. The same seed can repeat a value across rows. Generated numbers can coincide with issued ones. Keep them out of live registration checks.

## Provider precedence and privacy

Register the provider on each generator that uses it. FakerPHP gives the most recently added provider precedence and clears its resolved-formatter cache when a provider is added. Re-adding this provider restores its formatter. Unrelated formatters and existing callbacks retain their behavior. Laravel factories and locale-specific generators can be separate instances. [Laravel factory registration](laravel.md#fakerphp-in-eloquent-factories)

Generated objects use the same canonical string, JSON and native serialization as parsed objects. Select a mask explicitly for display. FakerPHP’s `unique()` tracks repeats within its generator. It throws `OverflowException` once no new value is left. Some types draw from a few published examples, so check the [generation domain](../reference/faker-quality.md#registered-generation-domains) first. `hk.brn` allows three unique calls. A repeated explicit seed allows only one. Generated values can coincide with issued identifiers. [Presentation and persistence](../guide/serialization.md)

## Constrain a factory's personal identifier

Call the native generator in the factory when the fixture needs [age bounds](../guide/generation.md#optional-age-bounds) or a specific date or sex. The provider continues to take selector, seed and clock. This standalone example uses FakerPHP for the display name and a native Estonian code for the test record. It needs no provider registration because it calls the native generator directly.

```php
<?php
require __DIR__.'/vendor/autoload.php';

use Faker\Factory;
use Faker\Generator;
use Stdnum\EE\Isikukood;
use Stdnum\Semantic\CivilAge;
use Stdnum\Semantic\EncodedSex;

$factory = static function (Generator $faker, \DateTimeImmutable $day): array {
    $id = Isikukood::fake(
        seed: 42, now: $day, sex: EncodedSex::Female,
        minAge: 21, maxAge: 30,
    );

    return ['name' => $faker->name(), 'personal_code' => $id->compact()];
};

$faker = Factory::create('en_US');
$now = new \DateTimeImmutable('2026-06-15 UTC');
$person = $factory($faker, $now);
$id = Isikukood::parse($person['personal_code'], now: $now);
$age = CivilAge::years($id, $now);
var_dump($id->encodedSex() === EncodedSex::Female); // bool(true)
var_dump($age >= 21 && $age <= 30); // bool(true)
```

The call `$factory($faker, $now)` returns a name and a canonical `personal_code` encoding female and an age from 21 to 30 inclusive. The explicit seed makes the personal code reproducible for a fixed day. The display name still comes from FakerPHP. With no native seed, PHP’s shared MT stream supplies one draw, so seeding FakerPHP or changing call order can change the code. The Estonian, Chinese and South African generators use `EncodedSex`. See [native option types](../guide/generation.md#encoded-sex-options) for other schemes.

In tests, check the [encoded components](../guide/components.md) against the requested bounds. Add a failure case for a [validator-only selector](../reference/faker-quality.md#registered-generation-domains) and expect `InvalidArgumentException`. [Personal requirements](../guide/personal-requirements.md) also let you exercise an unavailable reading.

## Produce related fixtures

Generate the establishment once and derive its company. Independent generator calls with the same seed cannot express this constraint.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Faker\Factory;
use Stdnum\FakerPHP\IdentifierProvider;
use Stdnum\FR\Siret;

$faker = Factory::create('en_US');
$faker->addProvider(new IdentifierProvider());
$site = $faker->stdnumIdentifier('fr.siret', seed: 42, now: new \DateTimeImmutable('2026-06-15'));
var_dump($site instanceof Siret); // bool(true)
$company = $site->toSiren();
var_dump($company->toSiret($site->nic)->value() === $site->value()); // bool(true)
```

[Other related fixtures and required inputs](../guide/relationships.md#coherent-fixtures)
