# Symfony

Use a standalone Validator constraint to check a field, or register the bundle in a Symfony application to enable validation, editable Form fields and scalar serialization. Supported component families are 6.4, 7 and 8. Choose a compatible family for all components. [Compatibility](../guide/compatibility.md)

[Validation](#validate-a-field) · [Bundle configuration](#bundle-registration) · [Forms](#editable-identifier-fields) · [Serializer](#serializer) · [Messages](#messages-and-privacy)

## Validate a field

Install the packages for standalone validation. A translator, container, Form and Serializer are optional.

```sh
composer require php-stdnum/php-stdnum symfony/validator
```

```php
use Stdnum\Symfony\Validator\Identifier;
use Symfony\Component\Validator\Validation;

$validator = Validation::createValidator();
$violations = $validator->validate('11111110', new Identifier(type: 'ro.vat'));
```

For attributes, use `Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()` and declare the constraint on your model.

```php
use Stdnum\Symfony\Validator\Identifier;
use Symfony\Component\Validator\Constraints\NotBlank;

final class Customer
{
    #[NotBlank]
    #[Identifier(type: 'ro.cnp', groups: ['Default'], payload: ['field' => 'customer'])]
    public mixed $personalNumber;

    #[Identifier(type: 'fi.hetu', options: ['allowArtificial' => true])]
    public mixed $finnishNumber;
}
```

`Identifier` accepts `type`, named native `options`, optional `now`, `message`, `groups` and `payload`. The generic constraint validates its configuration eagerly. It supplies no parameters for custom messages, so `{{ reason }}` and `{{ type }}` remain literal. Null and the empty string are skipped. Add `NotNull` or `NotBlank` for presence. Strings and exact matching registered objects are reparsed under the configured policy. Other PHP types fail without coercion.

Standard YAML and XML Validator mappings support both `Identifier` and `Stdnum\RO\Cnp\Symfony\CnpConstraint`. For example, in `config/validator/validation.yaml`:

```yaml
App\Dto\Customer:
    properties:
        vat:
            - Stdnum\Symfony\Validator\Identifier: { type: ro.vat }
        personalNumber:
            - Stdnum\RO\Cnp\Symfony\CnpConstraint: { minAge: 18 }
```

Use PHP mapping or attributes for a reference time or another object option. In YAML, select a `Gender` with `!php/enum Stdnum\RO\Cnp\Enum\Gender::Female`. Native parser options must have their declared PHP types. XML mapping values are strings, so XML cannot supply a boolean, enum or object option. Passing XML text to a typed enum or object parameter such as `gender` or `now` produces a PHP type error naming the parameter and its required type.

## Bundle registration

In a FrameworkBundle application, install the matching components. For the 7.4 line:

```bash
composer require 'symfony/framework-bundle:7.4.*' 'symfony/validator:7.4.*'
```

Register the bundle manually in `config/bundles.php`. The library has no Flex recipe.

```php
return [
    Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all' => true],
    Stdnum\Symfony\StdnumBundle::class => ['all' => true],
];
```

An application using only validation can configure the following.

```yaml
# config/packages/framework.yaml
framework:
    validation: { enabled: true }

# config/packages/stdnum.yaml
stdnum:
    validation: true
    forms: false
    serializer: { enabled: false }
    doctrine: { enabled: false }
```

```bash
php bin/console cache:clear
php bin/console cache:warmup
```

| Setting under `stdnum` | Default | Effect |
| --- | --- | --- |
| `validation` | `true` | Registers the generic and CNP constraint validators. Set false for a host without Validator. |
| `forms` | `auto` | Registers the field when Form is installed. Use true to require it or false to disable it. |
| `serializer.enabled` | `false` | Registers the normalizer when explicitly enabled. Default representation is canonical. |
| `doctrine.enabled` | `false` | Registers generated DBAL mappings through DoctrineBundle. [Doctrine setup](doctrine.md) |

These features can be enabled independently. An explicitly enabled feature with a missing component fails during setup. Configure the corresponding host feature under `framework` too. The dedicated `Stdnum\RO\Cnp\Symfony\StdnumRoCnpBundle` supports CNP-specific constraints and requires Validator. It can coexist with the generic bundle.

Use literal values for the package feature switches and default representation. These are resolved during container compilation. Choose different literals in environment-specific package files or Symfony’s `when@prod` configuration.

For a manual uninstall, first remove the `stdnum` configuration, registered bundles and application service references, mappings or form types that depend on the package. Then run `composer remove php-stdnum/php-stdnum` so cache-rebuild scripts can boot the remaining application.

## Editable identifier fields

Install the matching `symfony/form` package and enable forms in the host and package configuration.

```bash
composer require 'symfony/form:7.4.*'
```

```yaml
framework:
    form: { enabled: true }
stdnum:
    forms: true
```

```php
use Stdnum\Symfony\Form\Type\IdentifierType;
use Symfony\Component\Validator\Constraints\NotBlank;

$builder->add('vat', IdentifierType::class, [
    'identifier_type' => 'ro.vat',
    'constraints' => [new NotBlank()],
]);
```

The model holds null or the exact selected class. Null renders as empty text. A valid submission becomes the selected object. Empty optional input becomes null. Set a server-side constraint for required fields. The field uses the native spelling rules with `trim: false`. Symfony text fields convert scalar submissions to strings before transformation. The direct transformer accepts strings or null. Invalid text leaves the field unsynchronized and visible for correction.

| Field option | Meaning |
| --- | --- |
| `identifier_type` | Required registered selector |
| `identifier_options` | Named native parser options such as `allowArtificial` for Finnish HETU |
| `identifier_now` | Fixed `DateTimeImmutable` reference instant |
| `identifier_format` | Exact native `Raw` or `Separated` enum case when supported. By default the field renders `compact()`. |

All registered identifiers support editable fields. Render the canonical or an editable native representation. An application can set the standard field-level `invalid_message` and `invalid_message_parameters` and supply translations in the validators domain. Symfony retains submitted view data for correction. Its Form error metadata can include the submitted value in the violation’s invalid value and `{{ value }}` parameter, even when the displayed message omits it. Choose what to record or expose from form errors. In a standalone host, Symfony's Validator extension supplies form errors and constraint groups.

```php
use Stdnum\Symfony\Form\Type\IdentifierType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

$factory = Forms::createFormFactoryBuilder()
    ->addExtension(new ValidatorExtension(Validation::createValidator()))
    ->getFormFactory();
$form = $factory->create(IdentifierType::class, options: [
    'identifier_type' => 'eu.vat',
    'required' => false,
]);
$form->submit('DE 135.792.460');
```

## Serializer

Install the matching Serializer and property helpers for nested DTOs, then enable the host serializer and the identifier normalizer.

```bash
composer require 'symfony/serializer:7.4.*' 'symfony/property-access:7.4.*' 'symfony/property-info:7.4.*'
```

```yaml
framework:
    serializer: { enabled: true }
stdnum:
    serializer:
        enabled: true
        representation: canonical
```

Canonical text is the default output. Deserialize it with the same class for a round trip, or request masking explicitly for display.

```php
use Stdnum\RO\Vat;

$vat = Vat::parse('11111110');
$json = $serializer->serialize($vat, 'json');
$same = $serializer->deserialize($json, Vat::class, 'json');
$masked = $serializer->serialize($vat, 'json', [
    'stdnum_representation' => 'masked',
]);
```

The normalizer uses priority 1000 ahead of ObjectNormalizer and JsonSerializableNormalizer. Higher-priority application normalizers can take precedence. Standalone consumers can register `Stdnum\Symfony\Serializer\IdentifierNormalizer` before their general normalizers. Its constructor accepts an optional presenter, translator and `defaultRepresentation` of `masked` or `canonical`.

Only exact registered classes use this scalar representation. Other objects proceed to the application's other normalizers. Denormalization requires an explicit registered FQCN and reparses strings or matching objects under native policy. Masked output cannot round-trip. Null is preserved in nullable DTO properties. Direct deserialization to a nonnullable identifier rejects null.

`stdnum_representation` requests a supported representation. `stdnum_options` supplies native named options, including `now` when supported. `stdnum_type` can confirm the target. Unknown `stdnum_` context keys and unsupported targets or formats raise `SerializationConfigurationException`. Invalid data raises `IdentifierSerializationException`, a `NotNormalizableValueException` carrying the identifier selector and a safe reason. During deserialization the exception also exposes Symfony’s property path and expected input types, including for nested DTO fields. Use the presenter or an application DTO for explicit metadata. [Disclosure and presentation](../guide/serialization.md)

## Messages and privacy

The English and Romanian catalogues use the `validators` domain. Application overrides are checked first for a type and reason such as `stdnum.types.ro.cnp.invalid_checksum`, then `stdnum.invalid_checksum`, then `stdnum.invalid_identifier`. In standalone Validator, injecting a translator into `IdentifierValidator` through the constraint-validator factory enables type-specific overrides. A builder translator alone translates the provided English aliases.

Violation codes preserve native reasons, including `input_too_large` and `unsupported_identifier_class`. The generic constraint reports `invalid_type` for an unsupported PHP type and `wrong_identifier_type` for a different registered object. The dedicated `CnpConstraint` accepts strings and skips null and the empty string. Other PHP types receive `invalid_type` and a message that names the expected string type. The dedicated constraint supplies `{{ reason }}` to its `message` property on parse failure, `{{ expected_gender }}` to `genderMessage` on a gender mismatch, and `{{ min_age }}` or `{{ max_age }}` to the corresponding age message. Both constraints set their violations’ invalid value to null. Their message parameters omit submitted identifiers. Symfony retains the validation root, and Form errors can retain submitted view data. Applications control custom messages, invalid form text, profiler roots, request logging and third-party traces. Configuration and missing-resource failures remain installation errors.
