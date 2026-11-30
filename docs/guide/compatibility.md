# Installation and compatibility

```sh
composer require php-stdnum/php-stdnum
```

## Core requirements

| Component | Requirement |
| --- | --- |
| PHP | 64-bit, Composer constraint `^8.3`. Tested on PHP 8.3, 8.4, 8.5 and 8.6. |
| Extensions | `ctype` and `json` |
| Third-party runtime packages | None for offline validation, formatting, detection and native generation |

Use `composer check-platform-reqs --no-dev` under the PHP binary that will run your application.

## Application profiles

Install the framework components your application uses. The table records the combinations exercised by php-stdnum. Upstream projects publish their own support policies.

| Integration | Locally tested combinations | PHP 8.6.0 coverage |
| --- | --- | --- |
| [Laravel](../integrations/laravel.md) | Framework 12 and 13 on PHP 8.3–8.5 | Laravel 13.44.1 |
| [Symfony](../integrations/symfony.md) | Symfony 6.4 and 7.4 on PHP 8.3–8.5, Symfony 8.1 on PHP 8.4–8.5 and Symfony 8.2 on PHP 8.4 | FrameworkBundle 8.1.12 with Form and Serializer 8.1.13 |
| [Doctrine](../integrations/doctrine.md) | DBAL 3.10 and 4.5 on PHP 8.3–8.5, plus DBAL 4.6.0 with ORM 3.8.0, DoctrineBundle 3.4.2 and FrameworkBundle 8.1.12 | DBAL 4.5.1 and ORM 3.8.0 on SQLite |
| [FakerPHP](../integrations/fakerphp.md) | FakerPHP 1.24.0 and 1.24.1 | Both versions |

Laravel's official support table lists PHP 8.2–8.5 for Laravel 12 and PHP 8.3–8.5 for Laravel 13. The Laravel 13 result on PHP 8.6 is a local compatibility result. Laravel 11 retains legacy code compatibility outside the supported matrix. The Composer conflict floor admits Laravel 10, which has no qualified release profile. [Laravel support policy](https://laravel.com/framework/docs/13.x/releases#support-policy)

The supported Symfony component families are 6.4, 7 and 8. Symfony 8 requires PHP 8.4 or newer. Choose matching component versions for the application. Forms, Serializer and Doctrine each have their own activation settings.

Doctrine uses DBAL `^3.10 || ^4.5` with optional ORM 3 and compatible DoctrineBundle. DoctrineBundle 3 requires PHP 8.4 or newer. SQLite and selected PostgreSQL and MariaDB configurations have been tested. Oracle MySQL remains unverified. The standard DoctrineBundle connection-local type provider is supported. Custom replacement providers are unsupported. The guard rejects wrong-class resolution and prohibited aliases. Missing registrations can instead produce an unknown-type error during conversion. Consult the integration guide for configuration and schema limits. [Doctrine setup](../integrations/doctrine.md) · [Exact host combinations](../../tests/Integration/run-host-matrix.py)
