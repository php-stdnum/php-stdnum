# Using identifiers

Choose the identifier for the field you received. Search the inventory by country, local name, abbreviation or purpose. For example, a historical ISBN field takes `Stdnum\Global\Isbn10` in PHP and the selector `global.isbn10` in a framework rule. An ISBN-13 field has its own class and selector. [Identifier inventory](../../IDENTIFIERS.md) · [Rules by jurisdiction and subject](../reference/README.md)

## Parse and format a known type

```php
use Stdnum\Global\Isbn10;
use Stdnum\Global\Isbn10Format;

$book = Isbn10::parse('0-395-36341-1');
echo $book->compact(), PHP_EOL;                   // 0395363411
echo $book->format(Isbn10Format::Masked), PHP_EOL; // 0********1
```

Pass a string so leading zeros survive. The scalar byte budget is 128 bytes before any trimming or normalization. Above it, the reason is `input_too_large`. Each type defines its input spelling, permitted separators and formats. An ISBN accepts separators, checks its control digit and preserves the leading zero. The mask is for display. Keep the original value or authorized canonical text when the field must round-trip. [Presentation and serialization](serialization.md)

## Handle invalid input

```php
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Isbn10;

$input = '0-395-36341-2';
var_dump(Isbn10::tryParse($input));                                // NULL
var_dump(Isbn10::isValid($input));                                 // bool(false)
var_dump(Isbn10::check($input) === GenericInvalidReason::InvalidChecksum); // bool(true)
```

`parse()` and the constructor throw a type-specific `Stdnum\InvalidNumberException` subclass on invalid input. Its `$reason` identifies the first failing check. Prefer `check()` when an import or form needs that reason without an exception. Some types distinguish failures such as an impossible date or a defunct administrative code. A missing required data file is an installation error and propagates through the nullable and boolean APIs too. [API contracts](../reference/api.md)

## Detect possible types

```php
use Stdnum\Detection\Scope;
use Stdnum\Stdnum;

$matches = Stdnum::detect('0-395-36341-1', Scope::global());
$best = $matches->best();
echo $best?->id, PHP_EOL; // Stdnum\Global\Isbn10
```

Choose `Scope::country()`, `region()`, `kind()`, `of(kind, region)` or `global()` for an international scheme. `everything()` scans every type and can match unrelated jurisdictions. Candidates expose the class in `id`, their supported purposes in `kinds`, and the successful structural checks in `corroborations`. `all()` lists every match and `top()` lists those with the highest score. A shared top score, or a broad scan spanning multiple jurisdictions, leaves `best()` null. Use the field's context to resolve ambiguous results.

When both views of the same official number match, the detector can return the personal identifier with the VAT facet. This applies to Spanish DNI, Czech RČ, Bulgarian EGN and Latvian personal code. A VAT-only scope can return the VAT class itself. Finnish VAT and Business ID remain separate candidates and can tie on an unprefixed number.

Offline checks establish the rules a value satisfies. For a question about current cross-border EU VAT registration, use the separate verification client. [Online verification](online-verification.md)
