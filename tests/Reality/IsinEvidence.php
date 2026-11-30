<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Stdnum\Global\Isin;

/** Development-only schema for four bounded public instrument observations. */
final class IsinEvidence
{
    private const array IDENTITIES = [
        'US0378331005' => ['Apple Inc.', 'Equity', 'Deutsche Börse', 'https://live.deutsche-boerse.com/equity/apple-inc'],
        'DE000BAY0017' => ['Bayer AG', 'Equity', 'Deutsche Börse', 'https://live.deutsche-boerse.com/equity/bayer-ag'],
        'DE000BASF111' => ['BASF', 'share', 'BASF', 'https://www.basf.com/global/en/investors/calendar-and-publications/service-for-shareholders/faq/share-and-dividend'],
        'FR0000121014' => ['LVMH', 'share', 'LVMH', 'https://www.lvmh.com/en/investors/frequently-asked-questions'],
    ];

    public static function assertCorpus(RealityCorpus $corpus): void
    {
        if ($corpus->identifier !== Isin::class) {
            foreach ($corpus->evidence as $row) {
                if (array_key_exists('instrument', $row)) {
                    throw new RuntimeException('Instrument observations require the global ISIN identifier.');
                }
            }

            return;
        }
        if ($corpus->country !== null || $corpus->scheme !== 'global'
            || $corpus->expectation !== RealityCorpus::EXPECT_ISSUED
            || $corpus->values !== array_keys(self::IDENTITIES)
            || array_keys($corpus->evidence) !== $corpus->values) {
            throw new RuntimeException('ISIN evidence requires four unique qualified global observations in order.');
        }
        foreach (['authority', 'endpoint', 'source_version', 'licence', 'attribution', 'modifications', 'personal_data'] as $field) {
            if (! is_string($corpus->source[$field] ?? null) || $corpus->source[$field] === '') {
                throw new RuntimeException('ISIN evidence requires attributed source metadata.');
            }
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
            throw new RuntimeException('ISIN source timestamp must equal its latest observation.');
        }
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array{authority:string,publisher:string,source_url:string,retrieved:string,instrument:array<string,string>}
     */
    public static function record(string $value, array $row): array
    {
        $record = $row['instrument'] ?? null;
        if (! isset(self::IDENTITIES[$value]) || ! is_array($record)
            || ($row['authority'] ?? null) !== 'isin-public-instrument'
            || array_diff(array_keys($row), ['authority', 'publisher', 'source_url', 'retrieved', 'instrument']) !== []
            || array_diff(array_keys($record), ['isin', 'name', 'type', 'source_version']) !== []) {
            throw new RuntimeException('Invalid or mixed public instrument evidence schema.');
        }
        $fields = [];
        foreach (['isin', 'name', 'type', 'source_version'] as $key) {
            $field = $record[$key] ?? null;
            if (! is_string($field) || $field === '') {
                throw new RuntimeException('ISIN instrument fields must be nonempty strings.');
            }
            $fields[$key] = $field;
        }
        $identity = self::IDENTITIES[$value];
        if ($fields['isin'] !== $value || $fields['name'] !== $identity[0]
            || $fields['type'] !== $identity[1] || ($row['publisher'] ?? null) !== $identity[2]
            || ($row['source_url'] ?? null) !== $identity[3]) {
            throw new RuntimeException('Public instrument identity or source correspondence is invalid.');
        }
        self::utc($row['retrieved'] ?? null);

        return ['authority' => 'isin-public-instrument', 'publisher' => $identity[2],
            'source_url' => $identity[3], 'retrieved' => $row['retrieved'], 'instrument' => $fields];
    }

    private static function utc(mixed $value): DateTimeImmutable
    {
        if (! is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}Z\z/D', $value) !== 1) {
            throw new RuntimeException('ISIN evidence requires complete UTC timestamps with six fractional digits.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i:s.u\Z') !== $value) {
            throw new RuntimeException('ISIN evidence has an invalid UTC calendar timestamp.');
        }

        return $date;
    }
}
