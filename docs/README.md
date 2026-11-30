# php-stdnum documentation

Start with the [installation and quick start](../README.md#installation). To find the right PHP class or framework selector for a field, search the [identifier inventory](../IDENTIFIERS.md) by country, local name, abbreviation or purpose.

## Guides

| Guide | Use it to |
| --- | --- |
| [Using identifiers](guide/usage.md) | Parse and format a known type, handle invalid input or detect possible types within a scope |
| [Native generation](guide/generation.md) | Build reproducible test data with a seed, a reference date and type-specific options |
| [Presentation and serialization](guide/serialization.md) | Choose masked or canonical output and control disclosure across application boundaries |
| [Online verification](guide/online-verification.md) | Check cross-border EU VAT registration and handle an undetermined result |
| [Installation and compatibility](guide/compatibility.md) | Check PHP requirements and tested framework combinations |

## Integrations

- [Laravel](integrations/laravel.md) covers validation rules, Eloquent casts, HTTP resources and factories.
- [Symfony](integrations/symfony.md) covers standalone validation, bundle configuration, forms and serialization.
- [Doctrine](integrations/doctrine.md) covers DBAL type registration, ORM mappings, DoctrineBundle and schema changes.
- [FakerPHP](integrations/fakerphp.md) covers provider registration, selectors, seeds and return types.

## Reference

- [Identifier rules and authoritative sources](reference/README.md) by jurisdiction and subject
- [API contracts](reference/api.md) for parsing, formatting, detection and typed failures
- [Generation by identifier](reference/faker-quality.md) for what each native generator constructs
- [Known limitations](reference/limitations.md) and the [register of rules with incomplete evidence](../PROVENANCE.md)
- [Identifier catalogue and known unsupported types](../IDENTIFIERS.md)

## Development

- [Contributing](../CONTRIBUTING.md) and [research methodology](development/research.md) for a first change or an identifier rule
- [Architecture](development/architecture.md) for shared mechanisms, registry design and deterministic generation
- [Testing and verification](development/testing.md) for local development and maintainer checks
- [Roadmap](development/roadmap.md) and [release maintenance](development/releasing.md)
- [Security reporting](../SECURITY.md), [code of conduct](../CODE_OF_CONDUCT.md), [license](../LICENSE) and [third-party notices](../NOTICE.md)
