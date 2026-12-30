# Verify EU VAT registration with VIES

Parsing a VAT number checks its national structure offline. VIES answers a separate question about registration for cross-border transactions within the EU. In v0.6.0, [php-stdnum/online](https://github.com/php-stdnum/online) handles that check. Version 0.1.0 of the online package works with both core v0.5.1 and the 0.6 series. The [v0.5.1 guide](https://github.com/php-stdnum/php-stdnum/blob/v0.5.1/docs/guide/online-verification.md) documents the original client.

Both examples run locally. Save each as `example.php` next to `vendor/` and run `php example.php`.

## Onboard a supplier

For an EU form that collects a VAT number **with its country prefix**, use `Stdnum\EU\Vat` (`eu.vat`). It selects the national validator and keeps the prefix in its canonical form. For a German-only field, use `Stdnum\DE\Vat` (`de.vat`) and store the country alongside the national digits. [EU VAT dispatch rules](../reference/eu.md#eu-vat-provenance-and-dispatch) · [Build a prefixed number from a national value](../reference/eu.md#country-prefix-and-dispatch)

This example needs the [core package](../../README.md#installation) and PHP's `pdo_sqlite` extension for the in-memory supplier table. Parse each input once and return the typed reason before writing anything on failure.

```php
<?php
require __DIR__.'/vendor/autoload.php';

use Stdnum\Contract\InvalidReason;
use Stdnum\EU\InvalidVatException;
use Stdnum\EU\Vat;

function onboard(\PDO $db, int $id, string $input): ?InvalidReason
{
    try {
        $vat = Vat::parse($input);
    } catch (InvalidVatException $failure) {
        return $failure->reason;
    }

    $insert = $db->prepare(
        'INSERT INTO suppliers (id, vat_number) VALUES (?, ?)'
    );
    $insert->execute([$id, $vat->compact()]);

    return null;
}

$db = new \PDO('sqlite::memory:');
$db->exec('CREATE TABLE suppliers (id INTEGER, vat_number TEXT)');

onboard($db, 1, 'DE 135 792 460');
echo $db->query('SELECT vat_number FROM suppliers')->fetchColumn(),
    PHP_EOL;

$failure = onboard($db, 2, 'DE 135 792 461');
echo $failure?->value, PHP_EOL;
```

The first line prints `DE135792460` for the synthetic supplier. Changing the last digit prints `invalid_checksum` and leaves the table with one row. [Laravel form requests and casts](../integrations/laravel.md) · [Symfony validation](../integrations/symfony.md) · [Doctrine types](../integrations/doctrine.md)

## Check a registration

For a new application, [install the core and online packages together](../../README.md#installation) and use `Stdnum\Online\Vies\ViesClient`. Its `verify()` method returns a `Stdnum\Online\VerificationResult`. Read `$result->verdict` and keep the check pending for `Undetermined`. [Try all three verdicts offline](#try-it-without-network-access) · [Configure VIES in PHP](https://github.com/php-stdnum/online/blob/main/docs/guide/vies.md#check-a-registration)

The core package validates VAT numbers offline without an HTTP client or `php-stdnum/online`. For the optional VIES client, see the [Laravel bindings](https://github.com/php-stdnum/online/blob/main/docs/guide/frameworks.md#laravel) and [Symfony service definitions](https://github.com/php-stdnum/online/blob/main/docs/guide/frameworks.md#symfony).

### Upgrade in two stages

If you use the VIES client in v0.5.1, install the new package alongside it. The two clients have separate namespaces.

```sh
composer require "php-stdnum/php-stdnum:^0.5.1" "php-stdnum/online:^0.1"
```

1. Replace `Stdnum\Vies\Vies` with `Stdnum\Online\Vies\ViesClient` in application services and container definitions. Pass a PSR-18 client and both PSR-17 factories (request and stream) to `Stdnum\Online\Transport`. Without the stream factory, an uncached VIES check returns `Undetermined` with `ConfigurationError` before dispatch. Use named arguments for cache and trader options. The old disclosure flag no longer enables storage by itself.
2. Update the [result handling](#registration-results) and [cache policy](#caching-and-privacy). Migrate or invalidate sessions, queued messages and stored verification results while v0.5.1 can still read their PHP classes. After the upgrade a missing enum can make `unserialize()` return `false` for the whole payload. A session read can discard unrelated fields too. Treat a failed read as missing data and keep the check pending. Preserve the original observation time if you recorded one. Keep missing metadata distinct from a negative answer.
3. Exercise all three verdicts, including in workers. Check serializers, reflection-based method lists and service bindings for references to the retired types. Review the lock file and test the application before changing the core dependency.

After migrating the verifier, update the core to the 0.6 series. Declare both dependencies together, rebuild the container, restart workers and repeat the tests. A worker started before the update keeps the classes it has loaded and fails when it needs another retired one. Applications using core classes directly should declare the compatible series themselves so a dependency update cannot silently choose another series.

```sh
composer require "php-stdnum/php-stdnum:^0.6" "php-stdnum/online:^0.1"
```

### Try it without network access

Supply your own HTTP implementation. This example uses Guzzle and its PSR-7 package.

```sh
composer require "guzzlehttp/guzzle:^7.10 || ^8.0" "guzzlehttp/psr7:^2.8 || ^3.0"
```

[Guzzle's mock handler](https://docs.guzzlephp.org/en/stable/testing.html#mock-handler) returns three synthetic replies in order. The client uses no cache by default.

```php
<?php
require __DIR__.'/vendor/autoload.php';

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Stdnum\EU\Vat;
use Stdnum\Online\Transport;
use Stdnum\Online\VerificationVerdict;
use Stdnum\Online\Vies\ViesClient;

$mock = new MockHandler([
    new Response(200, [], '{"countryCode":"DE","vatNumber":"135792460","requestDate":"2026-06-15T00:00:00Z","valid":true}'),
    new Response(200, [], '{"countryCode":"DE","vatNumber":"135792460","requestDate":"2026-06-15T00:00:00Z","valid":false}'),
    new Response(503),
]);
$client = new Client(['handler' => $mock]);
$factory = new HttpFactory();
$verifier = new ViesClient(new Transport($client, $factory, $factory));
$vat = Vat::parse('DE 135 792 460');

for ($i = 0; $i < 3; ++$i) {
    $result = $verifier->verify($vat);
    echo match ($result->verdict) {
        VerificationVerdict::Positive => 'Confirmed',
        VerificationVerdict::Negative => 'Review registration',
        VerificationVerdict::Undetermined => 'Pending',
        default => 'Pending',
    }, PHP_EOL;
}
```

The output is `Confirmed`, `Review registration` and `Pending` on separate lines. For other HTTP implementations and service-specific options, see the [VIES client guide](https://github.com/php-stdnum/online/blob/main/docs/guide/vies.md).

### Registration results

`Stdnum\Online\VerificationResult` replaces `Stdnum\Verification\ExistenceResult`. Match `$result->verdict` using `Stdnum\Online\VerificationVerdict` in place of `$result->status` and `Stdnum\Verification\ExistenceStatus`.

| Old status and predicate | New verdict | Meaning |
| --- | --- | --- |
| `Exists`, `isExists()` | `Positive` | VIES confirmed registration for intra-EU transactions at the time checked. |
| `NotExists`, `isNotExists()` | `Negative` | VIES returned `valid: false` for the requested country and number without reporting an error. A domestically registered trader can receive this answer. |
| `Undetermined`, `isUndetermined()` | `Undetermined` | Keep the verification pending. Preserve earlier completed checks. |

A result object is truthy even when verification failed. Always inspect its verdict. A bare `false`, a contradictory reply or a failed request leaves registration undetermined. No verdict establishes ownership or supplies a national validation rule. If your tests used `exists()`, `notExists()` or `undetermined()` to build results, use synthetic HTTP replies as above to exercise the client too.

For `Undetermined`, `$result->reason` now uses `Stdnum\Online\Outcome`. Map the old `Stdnum\Verification\UndeterminedReason` cases as follows.

| Previous case | New case |
| --- | --- |
| `Timeout` | `Timeout` |
| `RateLimited` | `Throttled` |
| `ServiceUnavailable` | `Unavailable` for an outage, an unknown code or HTTP 404, 408 or 5xx. `AccessDenied` for `IP_BLOCKED`, `VAT_BLOCKED` or HTTP 401 or 403. `ServiceError` for `INVALID_INPUT`, an `INVALID_REQUESTER_*` code or another unexpected status. `Redirect` for 3xx |
| `TransportError` | `TransportError` |
| `MalformedResponse` | `Malformed`, `TooLarge` above 65,536 bytes or `Unavailable` for an incomplete body |

Even an HTTP 200 response can report a service error in `errorWrappers`. An error or a failed action takes precedence over a registration flag. If you simulate responses, include the exact `countryCode`, the national `vatNumber` as a string and a JSON boolean in `valid`.

`OutOfScope` and `ConfigurationError` can prevent dispatch. Repeated JSON keys, mismatched lengths, conflicting VAT echoes and a reported failure can now turn a previously conclusive answer into `Undetermined`. That includes a French number whose two-character key is `FR`, if VIES repeats the number without its key. Any exception from the HTTP client now gives `TransportError`. The v0.5.1 client let exceptions outside PSR-18 reach your code, so watch this reason where you relied on that. Keep unfamiliar reasons pending. Review `httpStatus` and `retryAfterSeconds` when available before deciding whether to retry. Update JSON consumers to use the explicit verdict and the new reason values. The diagnostic projection omits trader details.

### Eligible VAT types

Remove type hints for `Stdnum\Verification\ExistenceVerifiable` and every condition on a retired name. After the upgrade such a condition is false without an error or a log entry, so the application skips the check. Look for these forms.

- `$vat instanceof ExistenceVerifiable`, `is_a()`, `is_subclass_of()` and `class_implements()`
- `method_exists($vat, 'existenceCountryCode')` and `is_callable()` on either retired method
- `class_exists(Vies::class)` and `interface_exists(ExistenceVerifiable::class)`
- a filter over `Registry::all()` that selects implementations of the old interface

This search lists them together with imports and string references. Replace `src` with your own directories. Names below `Stdnum\Online` belong to the new client. If an import gives a class another name, search for that name too.

```sh
grep -rnwE 'Vies|Stdnum\\+Verification|Existence(Verifiable|Result|Status)|existence(CountryCode|NationalNumber)' src
```

The client accepts `Stdnum\EU\Vat` or `Stdnum\Contract\NationalVatNumber`. The national interface describes offline dispatch. The client separately checks the [registered type](../reference/api.md#registry-and-detection) against its supported selectors. Replace custom wrappers with the underlying registered object. Pass `eu.vat` or any of these 27 national types directly to `verify()`.

- `at.vat`, `be.vat`, `bg.vat`, `cy.vat`, `cz.vat`, `de.vat`, `dk.vat`, `ee.vat`, `es.vat`
- `fi.vat`, `fr.vat`, `gr.vat`, `hr.vat`, `hu.vat`, `ie.vat`, `it.partita_iva`, `lt.vat`, `lu.vat`
- `lv.vat`, `mt.vat`, `nl.vat`, `pl.vat`, `pt.vat`, `ro.vat`, `se.vat`, `si.vat`, `sk.vat`

All 28 types lose `existenceCountryCode()` and `existenceNationalNumber()`. If you also used them outside verification, read `$vat->prefix` and `$vat->toNational()->value()` from an EU VAT object. For a national object use `$national->value()` and look up its ISO code with `\Stdnum\Registry\Registry::resolve($national::class)['iso']`. The Greek VAT prefix is `EL` for ISO `GR`. Keep numbers as strings to preserve leading zeros.

You do not need to convert a national number before verification. `Vat::fromNational()` revalidates the input. If you need that conversion for another purpose, preserve the original reference day for the date-sensitive Bulgarian, Czech and Latvian forms.

### Network boundary

Constructing a client makes no request. An uncached verification sends the prefix and national number in a JSON body to the European Commission’s [REST API](https://ec.europa.eu/taxation_customs/vies/#/technical-information). Allow POST to `https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number`. Submit only authorized values. Set finite connection and response timeouts, disable redirects and automatic retries, and keep request and response bodies out of logs.

## Caching and privacy

To enable caching, supply a PSR-16 cache and a stable, high-entropy `cacheKeySecret` from application configuration. Keep it separate from the backend. Positive results default to 86,400 seconds. Negative results require a positive `negativeTtl`. Undetermined results are never cached. A hit sets `fromCache` and preserves `observedAt` and the original HTTP status. That time records the client's observation.

`Stdnum\Online\Vies\TraderInfo` replaces `Stdnum\Verification\TraderInfo`. The optional `$result->trader` still exposes nullable `name` and `address`. A sole trader's details may identify a person. The old `cacheTraderInfo` switch controlled both disclosure and storage. Choose them separately now.

- Leave both flags off to omit trader details. This also replaces `withoutTrader()` when the caller only needs a verdict.
- Set `includeTraderInfo: true` for authorized access without persistence. This bypasses even a configured cache, so an earlier verdict cannot hide requested details.
- To retain those details, also set `cacheTraderInfo: true` with a configured cache and a positive `ttl`. Review access controls and retention first.

Encoding the trader object itself exports its name and address. The result’s diagnostic JSON omits them. Keep raw objects out of logs.

The new key namespace and data format isolate the cache from v0.5.1. Expect cold reads after migration. Let old entries expire or remove them by namespace under your retention policy. Never reuse serialized verification objects across releases. For rollback, restore the [application and lock file together](compatibility.md#upgrading-from-v051).

Change `onCacheFailure` to accept only `Stdnum\Online\Vies\CacheOperation` (`Read` or `Write`) in place of `Stdnum\Vies\ViesCacheOperation` and the exception. An observer that still requires two arguments or declares the old enum stops reporting without an error, although the counters keep working. A refused write now reports `Write` without `Stdnum\Vies\ViesCacheWriteRefusedException`. Keep using `cacheFailures()`, `cacheReadFailures()` and `cacheWriteFailures()` for counts. A failed read allows a live call. A failed write preserves the verdict.
