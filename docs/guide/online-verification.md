# Verify EU VAT registration with VIES

Parsing a VAT number checks its national structure offline. To check whether a trader's number is registered for cross-border transactions within the EU, make a separate call to the European Commission's VIES service. Use an eligible national VAT object or `Stdnum\EU\Vat`.

## Onboard a supplier

For an EU supplier form that collects a VAT number **with its country prefix**, use `Stdnum\EU\Vat` (`eu.vat`). It selects the national validator from the prefix and keeps the prefix in its canonical form. For a field defined as a German national VAT number, use `Stdnum\DE\Vat` (`de.vat`) and store the country alongside the national digits. [EU VAT dispatch rules](../reference/eu.md#eu-vat-provenance-and-dispatch)

Suppose an ERP is adding a supplier to a table with an integer ID and a `vat_number` text column. Parse once at the form boundary. On invalid input, return the typed reason to the caller before writing anything.

```php
use Stdnum\EU\InvalidVatException;
use Stdnum\EU\Vat;

try {
    $vat = Vat::parse($submittedVat);
} catch (InvalidVatException $failure) {
    return $failure->reason;
}

$insert = $db->prepare('INSERT INTO suppliers (id, vat_number) VALUES (?, ?)');
$insert->execute([$supplierId, $vat->compact()]);
```

For example, the synthetic input `DE 135 792 460` stores `DE135792460`. Changing the last digit to `1` returns `GenericInvalidReason::InvalidChecksum`. A successful insert records a structurally valid number. An application that needs a registration verdict can run the optional check below for an authorized supplier. Keep synthetic examples offline. [Laravel form requests and casts](../integrations/laravel.md) · [Symfony validation](../integrations/symfony.md) · [Doctrine types](../integrations/doctrine.md)

## Check a registration

Supply your application's PSR-18 HTTP client, PSR-17 request factory and PSR-16 cache. Keep a nonempty cache-key secret in application configuration, separate from the cache backend. Pass an authorized VAT number from the application.

Configure finite connection and overall request timeouts on the injected HTTP client, including read timeouts where supported. Choose deadlines within the application’s response budget. A timeout yields `Undetermined`.

```php
use Stdnum\Verification\ExistenceStatus;
use Stdnum\Vies\Vies;

$verifier = new Vies($httpClient, $requestFactory, $cache, $cacheKeySecret);
$result = $verifier->verify($vat);
$nextStep = match ($result->status) {
    ExistenceStatus::Exists => 'registration_confirmed',
    ExistenceStatus::NotExists => 'review_registration',
    ExistenceStatus::Undetermined => 'verification_pending',
};

$record = $db->prepare('INSERT INTO supplier_vat_checks
    (supplier_id, vat_number, status, reason, observed_at) VALUES (?, ?, ?, ?, ?)');
$observedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$record->execute([
    $supplierId, $vat->compact(), $result->status->name,
    $result->reason?->value, $observedAt->format(DATE_ATOM),
]);
```

A completed positive confirms cross-border registration at the time checked. A completed negative requires the explicit invalid service code together with a false validity flag. A domestically registered trader may receive that result. A negative supplies no structural validation rule. A timeout, rate limit, unavailable member state, malformed or contradictory response produces `Undetermined`. Its `reason` can guide a later retry. [Commission response vocabulary](https://ec.europa.eu/taxation_customs/vies/rest-api/translations?lang=en)

Use `$nextStep` to route the invoice or onboarding task. On a timeout or temporary outage, keep verification pending and schedule a bounded retry with backoff. Preserve earlier completed checks when recording a failed attempt. `observed_at` is the application's timestamp for receiving the result, which may have come from cache. The result carries no authority timestamp. The application remains responsible for deciding tax treatment and meeting regulatory requirements.

## Caching and privacy

Positive results are cached for one day by default. Negative results are cached only if you supply a positive `negativeTtl`. Undetermined results are never cached. Cache read failures fall through to a live lookup. A failed cache write preserves the completed result. Use `cacheReadFailures()` and `cacheWriteFailures()` or the optional `onCacheFailure` observer to monitor the store.

The default result and cache entry omit trader names and addresses. Set `cacheTraderInfo: true` only if you are authorized to receive and retain those details. They may identify a sole trader. Configure request logging and retention accordingly.

The client uses the Commission's REST endpoint. The Commission's contracted interface is SOAP, and the REST response can change. Keep generated fixtures offline and inject a test client for application tests.
