# Generate test identifiers

Call the type's native `fake()` method for a fixture you can pass directly to your application. No FakerPHP installation is required.

```php
use Stdnum\Global\Isbn10;

$book = Isbn10::fake(seed: 42);
echo $book->compact(), PHP_EOL; // 064861526X
```

Within a package version, a selector with the same seed and options reproduces its value across supported PHP runtimes. For date-dependent generators, also supply the same reference date and timezone. The same instant can fall on different civil dates in different timezones. Exact generated strings can change between versions when an implementation or an authority rule changes. Pin the version when persisting snapshot expectations. Without a seed, each call obtains a random starting seed. Repeated values are possible.

## Dates and type-specific options

```php
use Stdnum\RO\Cnp\Cnp;

$now = new DateTimeImmutable('2026-06-15T00:00:00Z');
$example = Cnp::fake(seed: 42, now: $now);
var_dump($example->compact() === Cnp::fake(seed: 42, now: $now)->compact()); // bool(true)
```

Romanian CNP supports `gender`, `minAge`, `maxAge`, `birthDate`, `county` and `foreignResident`. Polish PESEL supports `sex`, `minAge`, `maxAge` and `birthDate`. Both default to ages 0 through 100. An explicit `birthDate` takes precedence over age-based date selection. Supplied age bounds must still be ordered and nonnegative. Impossible date requests raise `InvalidArgumentException` before the generator draws a value. [Romanian identifiers](../reference/ro.md) · [Polish identifiers](../reference/pl.md)

## What a fixture guarantees

The generation catalogue identifies which selectors implement `Stdnum\Contract\Fakeable` and the construction domain for each. Some generators construct only the field's spelling. Others enforce documented components or compute specific check digits. A published specimen pool has its own permitted use, such as the payment card generator's four Visa Acceptance sandbox numbers. Validator-only types offer no `fake()` method. [Generation by identifier](../reference/faker-quality.md#registered-generation-domains)

A fixture can coincide with an issued value. Generating one establishes neither uniqueness nor a holder's identity, allocation, registration or nonassignment. OIB and NIP, for example, can identify natural persons as well as other entities. Keep synthetic test data out of live issuer and verification services.

For FakerPHP formatters and Laravel factories, register the optional provider. For the seed-width, call-order and clock contracts behind reproducible fixtures, see the architecture guide. [FakerPHP](../integrations/fakerphp.md) · [Deterministic generation and time](../development/architecture.md#deterministic-generation-and-time)
