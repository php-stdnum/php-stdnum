<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use UnexpectedValueException;

/**
 * Live EU VIES conformance probe — the reality gate for the national VAT types.
 *
 * The caller selects national VAT types from the registry via RealityCorpus::ofKind().
 *
 * VIES is the Commission's façade over each member state's own VAT register, so
 * a `VALID` answer is the issuing authority stating that this exact number is
 * registered today. That makes it decisive in one direction only, and the
 * asymmetry is the whole contract:
 *
 *   - **VIES says VALID and we reject → our rule is wrong.** A false negative
 *     against a real, currently-registered trader. No document outranks this.
 *   - **VIES says INVALID and we accept → says nothing.** VIES answers
 *     *existence*, not *structure*; an unassigned but well-formed number is
 *     correctly accepted by a format validator (Vat and online verification). Only an authority
 *     that separates the two (BE KBO's `ONGELDIG`) can evidence a false
 *     positive — see {@see KboProbe}.
 *
 * Keep this test probe independent of the application client. It must accept
 * raw corpus values so that a local parser regression cannot hide a rejection.
 */
final class ViesProbe
{
    private const ENDPOINT = 'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/%s/vat/%s';

    /**
     * VIES addresses Greece as `EL`, not its ISO code `GR`.
     *
     * Getting this wrong does not produce an error — VIES answers, and the
     * answer is "not registered". Four genuine Greek registrations were
     * therefore reported as `lapsed` rather than checked, which is the quiet
     * failure mode this whole harness exists to avoid: a gate that looks like it
     * ran and did not.
     */
    private static function viesCountry(string $iso): string
    {
        return $iso === 'GR' ? 'EL' : $iso;
    }

    /**
     * @param  int|null  $maxCacheAgeSeconds  How stale a cached VIES body may be and
     *                                        still be used. Null replays the cache at
     *                                        any age, so a caller that means "live"
     *                                        must pass {@see RealityHttp::LIVE_MAX_AGE_SECONDS}.
     *
     * Required, with no default, because the default was the defect: when the
     * parameter was added, one of the two live call sites passed it and the
     * other went on constructing `new ViesProbe($http)` — a "live VIES" gate
     * served entirely from disk, in 0.1s, without contacting a single register.
     * A probe that cannot be built without answering "how stale is too stale"
     * cannot silently answer "any age".
     */
    public function __construct(private readonly RealityHttp $http, private readonly ?int $maxCacheAgeSeconds)
    {
    }

    /**
     * Ask VIES about a bare national VAT number.
     *
     * `Unassigned` rather than `StructurallyInvalid` is deliberate for a
     * negative answer: VIES's `INVALID` means "not a registered trader", which
     * a structural validator has no obligation to reject.
     */
    public function check(string $countryCode, string $nationalNumber): RealityVerdict
    {
        try {
            $body = $this->http->get(sprintf(self::ENDPOINT, rawurlencode(self::viesCountry($countryCode)), rawurlencode($nationalNumber)), true, $this->maxCacheAgeSeconds);
        } catch (UnexpectedValueException) {
            return RealityVerdict::InvalidResponse;
        }

        return self::verdict($body);
    }

    public static function verdict(?string $body): RealityVerdict
    {
        if ($body === null) {
            return RealityVerdict::Indeterminate;
        }

        /** @var mixed $decoded */
        $decoded = json_decode($body, true);
        if (! is_array($decoded)) {
            return RealityVerdict::InvalidResponse;
        }

        $error = array_key_exists('userError', $decoded) ? $decoded['userError'] : '';
        if (($decoded['actionSucceed'] ?? null) === false) {
            $errors = $decoded['errorWrappers'] ?? null;
            $error = is_array($errors) && count($errors) === 1 && is_array($errors[0] ?? null)
                ? $errors[0]['error'] ?? null : null;
        }
        if (in_array($error, [
            'MS_UNAVAILABLE', 'SERVICE_UNAVAILABLE', 'TIMEOUT', 'SERVER_BUSY',
            'GLOBAL_MAX_CONCURRENT_REQ', 'GLOBAL_MAX_CONCURRENT_REQ_TIME',
            'MS_MAX_CONCURRENT_REQ', 'MS_MAX_CONCURRENT_REQ_TIME', 'VAT_BLOCKED', 'IP_BLOCKED',
        ], true)) {
            return RealityVerdict::Indeterminate;
        }
        if (! is_bool($decoded['isValid'] ?? null) || ($decoded['actionSucceed'] ?? null) === false) {
            return RealityVerdict::InvalidResponse;
        }

        return match ($error) {
            '', 'VALID' => $decoded['isValid'] ? RealityVerdict::Valid : RealityVerdict::InvalidResponse,
            'INVALID' => $decoded['isValid'] ? RealityVerdict::InvalidResponse : RealityVerdict::Unassigned,
            default => RealityVerdict::InvalidResponse,
        };
    }

    /**
     * VIES's whole decoded reply, for a caller that has to RECORD what it was told
     * — `isValid`, `userError`, `requestDate` — rather than only act on it. Null
     * when nothing usable came back, which is no answer, never a negative one.
     *
     * `$useCache: false` keeps the body off disk entirely. A harvest asks about
     * numbers before it knows whose they are, and a VIES body names the holder and
     * their address — for a sole trader, a natural person's.
     *
     * @return array<string, mixed>|null
     */
    public function reply(string $countryCode, string $nationalNumber, bool $useCache = true): ?array
    {
        $body = $this->http->get(sprintf(self::ENDPOINT, rawurlencode(self::viesCountry($countryCode)), rawurlencode($nationalNumber)), $useCache, $this->maxCacheAgeSeconds);
        /** @var mixed $decoded */
        $decoded = $body === null ? null : json_decode($body, true);
        if (! is_array($decoded) || ! array_key_exists('isValid', $decoded)) {
            return null;
        }

        $reply = [];
        foreach ($decoded as $key => $value) {
            $reply[(string) $key] = $value;
        }

        return $reply;
    }

    /**
     * The trader name VIES returns, when it returns one. Used only to evidence
     * that a rejected number belongs to a real registered business; never
     * committed to a corpus.
     */
    public function traderName(string $countryCode, string $nationalNumber): ?string
    {
        $body = $this->http->get(sprintf(self::ENDPOINT, rawurlencode(self::viesCountry($countryCode)), rawurlencode($nationalNumber)), true, $this->maxCacheAgeSeconds);
        if ($body === null) {
            return null;
        }

        /** @var mixed $decoded */
        $decoded = json_decode($body, true);
        if (! is_array($decoded) || ! isset($decoded['name']) || ! is_string($decoded['name'])) {
            return null;
        }

        $name = trim($decoded['name']);

        return ($name === '' || $name === '---') ? null : $name;
    }
}
