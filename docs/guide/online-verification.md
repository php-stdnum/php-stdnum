# Verify EU VAT registration with VIES

Parsing a VAT number checks its national structure offline. To check whether a trader's number is registered for cross-border transactions within the EU, make a separate call to the European Commission's VIES service. Use an eligible national VAT object or `Stdnum\EU\Vat`.

## Check a registration

Supply your application's PSR-18 HTTP client, PSR-17 request factory and PSR-16 cache. Keep a nonempty cache-key secret in application configuration, separate from the cache backend. Pass an authorized VAT number from the application.

Configure finite connection and overall request timeouts on the injected HTTP client, including read timeouts where supported. Choose deadlines within the application’s response budget. A timeout yields `Undetermined`.

```php
use Stdnum\EU\Vat;
use Stdnum\Verification\ExistenceStatus;
use Stdnum\Vies\Vies;

$verifier = new Vies($httpClient, $requestFactory, $cache, $cacheKeySecret);
$result = $verifier->verify(Vat::parse($submittedVat));
$message = match ($result->status) {
    ExistenceStatus::Exists => 'Registered for cross-border EU trade',
    ExistenceStatus::NotExists => 'No current cross-border EU registration confirmed',
    ExistenceStatus::Undetermined => 'No verdict available',
};
```

A completed positive confirms cross-border registration at the time checked. A completed negative requires the explicit invalid service code together with a false validity flag. A domestically registered trader may receive that result. A negative supplies no structural validation rule. A timeout, rate limit, unavailable member state, malformed or contradictory response produces `Undetermined`. Its `reason` can guide a later retry. [Commission response vocabulary](https://ec.europa.eu/taxation_customs/vies/rest-api/translations?lang=en)

## Caching and privacy

Positive results are cached for one day by default. Negative results are cached only if you supply a positive `negativeTtl`. Undetermined results are never cached. Cache read failures fall through to a live lookup. A failed cache write preserves the completed result. Use `cacheReadFailures()` and `cacheWriteFailures()` or the optional `onCacheFailure` observer to monitor the store.

The default result and cache entry omit trader names and addresses. Set `cacheTraderInfo: true` only if you are authorized to receive and retain those details. They may identify a sole trader. Configure request logging and retention accordingly.

The client uses the Commission's REST endpoint. The Commission's contracted interface is SOAP, and the REST response can change. Keep generated fixtures offline and inject a test client for application tests.
