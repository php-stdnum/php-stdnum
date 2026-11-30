<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Stdnum\Global\Lei;

/** Development-only schema for three qualified public legal-organisation observations. */
final class GleifEvidence
{
    private const array IDENTITIES = [
        '506700GE1G29325QX363' => ['Global Legal Entity Identifier Foundation', '2JZ4'],
        '8I5DZWZKVSZI1NUHU748' => ['JPMORGAN CHASE & CO.', 'XTIQ'],
        '7H6GLXDRUGQFU57RNE97' => ['JPMorgan Chase Bank, National Association', '62VJ'],
    ];

    public static function assertCorpus(RealityCorpus $corpus): void
    {
        if ($corpus->identifier !== Lei::class) {
            foreach ($corpus->evidence as $row) {
                if (array_key_exists('gleif', $row)) {
                    throw new RuntimeException('GLEIF observations require the global LEI identifier.');
                }
            }

            return;
        }
        if ($corpus->country !== null || $corpus->scheme !== 'global'
            || $corpus->expectation !== RealityCorpus::EXPECT_ISSUED) {
            throw new RuntimeException('GLEIF observations require the issued global LEI scope.');
        }
        foreach ([
            'authority' => 'Global Legal Entity Identifier Foundation (GLEIF)',
            'endpoint' => 'https://api.gleif.org/api/v1/lei-records',
            'source_version' => 'GLEIF API v1 / LEI-CDF 3.1',
            'licence' => 'CC0-1.0',
            'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/',
            'terms_url' => 'https://www.gleif.org/en/meta/lei-data-terms-of-use',
        ] as $field => $expected) {
            if (($corpus->source[$field] ?? null) !== $expected) {
                throw new RuntimeException('Invalid GLEIF source identity, version or data terms.');
            }
        }
        if ($corpus->values !== array_keys(self::IDENTITIES)
            || array_keys($corpus->evidence) !== $corpus->values) {
            throw new RuntimeException('GLEIF evidence must retain the three unique qualified observations in order.');
        }
        $latest = null;
        foreach ($corpus->values as $value) {
            $row = self::record($value, $corpus->evidence[$value]);
            $date = self::utc($row['retrieved']);
            if ($latest === null || $date > $latest) {
                $latest = $date;
            }
        }
        if (self::utc($corpus->source['retrieved'] ?? null) != $latest) {
            throw new RuntimeException('GLEIF source timestamp must equal the latest retained observation.');
        }
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array{authority:string,source_url:string,retrieved:string,gleif:array<string,string>}
     */
    public static function record(string $value, array $row): array
    {
        $record = $row['gleif'] ?? null;
        $keys = ['lei', 'legal_name', 'legal_form', 'entity_status', 'registration_status',
            'initial_registration_date', 'last_update_date', 'source_version', 'golden_copy_publish_date', 'observed_at'];
        if (! is_array($record) || ($row['authority'] ?? null) !== 'gleif'
            || array_diff(array_keys($row), ['authority', 'source_url', 'retrieved', 'gleif']) !== []
            || array_diff(array_keys($record), $keys) !== [] || array_diff($keys, array_keys($record)) !== []) {
            throw new RuntimeException('Invalid or mixed GLEIF observation schema.');
        }
        $rawRecord = $record;
        $record = [];
        foreach ($keys as $key) {
            $field = $rawRecord[$key];
            if (! is_string($field) || $field === '') {
                throw new RuntimeException('GLEIF observation fields must be nonempty strings.');
            }
            $record[$key] = $field;
        }
        if (! isset(self::IDENTITIES[$value]) || $record['lei'] !== $value
            || [$record['legal_name'], $record['legal_form']] !== self::IDENTITIES[$value]
            || ($row['source_url'] ?? null) !== 'https://api.gleif.org/api/v1/lei-records/'.$value
            || ! in_array($record['entity_status'], ['ACTIVE', 'INACTIVE'], true)
            || ! in_array($record['registration_status'], ['ISSUED', 'LAPSED', 'PENDING_TRANSFER', 'PENDING_ARCHIVAL', 'RETIRED', 'MERGED', 'DUPLICATE', 'ANNULLED'], true)
            || $record['source_version'] !== 'GLEIF API v1 / LEI-CDF 3.1'
            || ($row['retrieved'] ?? null) !== $record['observed_at']) {
            throw new RuntimeException('GLEIF evidence identity, URL, version or separate status fields are invalid.');
        }
        $observed = self::utc($row['retrieved']);
        if (self::utc($record['initial_registration_date']) > self::utc($record['last_update_date'])
            || self::utc($record['last_update_date']) > $observed
            || self::utc($record['golden_copy_publish_date']) > $observed) {
            throw new RuntimeException('GLEIF observation has inconsistent dated facts.');
        }

        return ['authority' => 'gleif', 'source_url' => $row['source_url'], 'retrieved' => $row['retrieved'], 'gleif' => $record];
    }

    private static function utc(mixed $value): DateTimeImmutable
    {
        if (! is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?Z\z/D', $value) !== 1) {
            throw new RuntimeException('GLEIF evidence requires a complete UTC timestamp.');
        }
        $normalized = str_contains($value, '.') ? substr($value, 0, 20).str_pad(substr($value, 20, -1), 6, '0').'Z' : substr($value, 0, -1).'.000000Z';
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $normalized, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i:s.u\Z') !== $normalized) {
            throw new RuntimeException('GLEIF evidence has an invalid UTC calendar timestamp.');
        }

        return $date;
    }
}
