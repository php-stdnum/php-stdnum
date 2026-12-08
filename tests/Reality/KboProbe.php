<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use UnexpectedValueException;

/**
 * Belgian Crossroads Bank for Enterprises (KBO/BCE) probe.
 *
 * KBO is the rare public authority that answers *structure* and *existence*
 * separately, which makes it the only source in this harness that can evidence
 * a **false positive**. KBO Public Search gives three answers:
 *
 *   - *"Foute of ontbrekende parameter."* — KBO's own validation refuses the
 *     number: it is structurally invalid (KBO Mobile said `ONGELDIG`). A validator
 *     that accepts it is wrong. (This is what falsifies the `00` control digit.)
 *   - *"Ondernemingsnummer 9999.999.999 bestaat niet in KBO."* — well-formed,
 *     simply not allocated to anyone (KBO Mobile: `NIET TOEGEWEZEN`). A format
 *     validator is *right* to accept it; this is not a finding.
 *   - an enterprise page — allocated and real. A validator that rejects it is
 *     wrong (false negative).
 *
 * The probe asked KBO Mobile until it answered every number with a technical-error
 * page (from 26 October 2026); KBO Public Search is the same official service and
 * tells the three answers apart in the words above.
 *
 * Everywhere else the harness can only prove false negatives, because VIES and
 * most registers conflate "malformed" with "not registered". Recording that
 * asymmetry honestly is the difference between a gate and a green light.
 */
final class KboProbe
{
    private const ENDPOINT = 'https://kbopub.economie.fgov.be/kbopub/toonondernemingps.html?ondernemingsnummer=%s&lang=nl';

    /**
     * @param  int|null  $maxCacheAgeSeconds  How stale a cached KBO page may be and
     *                                        still be used. Null replays the cache at
     *                                        any age; a caller that means "live" passes
     *                                        {@see RealityHttp::LIVE_MAX_AGE_SECONDS}.
     *
     * Required for the same reason as on {@see ViesProbe}: this probe is the
     * only false-positive evidence in the harness, and it was asking `get($url)`
     * with no age bound at all, so "KBO says ONGELDIG" could be a page fetched
     * an arbitrarily long time ago.
     */
    public function __construct(private readonly RealityHttp $http, private readonly ?int $maxCacheAgeSeconds)
    {
    }

    /**
     * @param  string  $enterpriseNumber  Ten digits, no separators.
     */
    public function check(string $enterpriseNumber): RealityVerdict
    {
        try {
            $body = $this->http->get(sprintf(self::ENDPOINT, rawurlencode($enterpriseNumber)), true, $this->maxCacheAgeSeconds);
        } catch (UnexpectedValueException) {
            return RealityVerdict::InvalidResponse;
        }

        return self::verdict($enterpriseNumber, $body);
    }

    /**
     * KBO's answer about one enterprise number, read from the page KBO served for it
     * (null when nothing came back).
     */
    public static function verdict(string $enterpriseNumber, ?string $body): RealityVerdict
    {
        if ($body === null || str_contains($body, 'technische fout opgetreden bij de verbinding met KBO Mobile')) {
            return RealityVerdict::Indeterminate;
        }

        if (str_contains($body, 'Foute of ontbrekende parameter')) {
            return RealityVerdict::StructurallyInvalid;
        }

        // Read before the allocated case: this page echoes the number too.
        if (str_contains($body, 'bestaat niet in KBO')) {
            return RealityVerdict::Unassigned;
        }

        // An allocated enterprise page echoes the number in KBO's own
        // `9999.999.999` presentation form.
        if (strlen($enterpriseNumber) === 10 && str_contains($body, self::formatted($enterpriseNumber))) {
            return RealityVerdict::Valid;
        }

        return RealityVerdict::InvalidResponse;
    }

    private static function formatted(string $enterpriseNumber): string
    {
        return substr($enterpriseNumber, 0, 4).'.'.substr($enterpriseNumber, 4, 3).'.'.substr($enterpriseNumber, 7, 3);
    }
}
