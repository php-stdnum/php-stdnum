<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** Development-only schema for three public legal units and four establishments. */
final class InseeEvidence
{
    private const array IDENTITIES = [
        '12002701600563' => ['120027016', 'INSTITUT NATIONAL DE LA STATISTIQUE ET DES ETUDES ECONOMIQUES (INSEE)', '7120', 'https://recherche-entreprises.api.gouv.fr/search?q=120027016&minimal=true&include=siege'],
        '55204944776279' => ['552049447', 'SOCIETE NATIONALE SNCF (SNCF)', '5599', 'https://recherche-entreprises.api.gouv.fr/search?q=552049447&minimal=true&include=siege'],
        '35600000000048' => ['356000000', 'LA POSTE', '5510', 'https://recherche-entreprises.api.gouv.fr/search?q=356000000&minimal=true&include=siege'],
        '35600000000051' => ['356000000', 'LA POSTE', '5510', 'https://recherche-entreprises.api.gouv.fr/search?q=35600000000051&per_page=1'],
    ];

    public static function assertCorpus(RealityCorpus $corpus): void
    {
        if (! in_array($corpus->identifier, ['Stdnum\\FR\\Siren', 'Stdnum\\FR\\Siret'], true)) {
            foreach ($corpus->evidence as $row) {
                if (array_key_exists('insee', $row)) {
                    throw new RuntimeException('Sirene observations require the French SIREN or SIRET identifier.');
                }
            }

            return;
        }
        $siren = $corpus->identifier === 'Stdnum\\FR\\Siren';
        $expected = $siren ? ['120027016', '552049447', '356000000'] : array_map(strval(...), array_keys(self::IDENTITIES));
        if ($corpus->country !== 'FR' || $corpus->scheme !== null
            || $corpus->expectation !== RealityCorpus::EXPECT_ISSUED
            || $corpus->values !== $expected
            || array_map(strval(...), array_keys($corpus->evidence)) !== $corpus->values) {
            throw new RuntimeException('French Sirene evidence requires the bounded unique observations in order.');
        }
        if (($corpus->source['authority'] ?? null) !== 'French public administration / INSEE Sirene register'
            || ($corpus->source['endpoint'] ?? null) !== 'https://recherche-entreprises.api.gouv.fr/search') {
            throw new RuntimeException('French Sirene evidence requires the qualified government source.');
        }
        foreach (['source_version', 'licence', 'attribution', 'modifications', 'personal_data'] as $field) {
            if (! is_string($corpus->source[$field] ?? null) || $corpus->source[$field] === '') {
                throw new RuntimeException('French Sirene evidence requires source attribution and context.');
            }
        }
        $latest = null;
        foreach ($corpus->values as $value) {
            $row = self::record($value, $corpus->evidence[$value]);
            if ($row['insee'][$siren ? 'siren' : 'siret'] !== $value) {
                throw new RuntimeException('French observation must correspond to the selected identifier.');
            }
            $date = self::utc($row['retrieved']);
            if ($latest === null || $date > $latest) {
                $latest = $date;
            }
        }
        if (self::utc($corpus->source['retrieved'] ?? null) != $latest) {
            throw new RuntimeException('French source timestamp must equal the latest retained observation.');
        }
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array{authority:string,source_url:string,retrieved:string,insee:array<string,string>}
     */
    public static function record(string $value, array $row): array
    {
        $record = $row['insee'] ?? null;
        if (($row['authority'] ?? null) !== 'insee-sirene-public' || ! is_array($record)
            || array_diff(array_keys($row), ['authority', 'source_url', 'retrieved', 'insee']) !== []
            || array_diff(array_keys($record), ['siren', 'siret', 'name', 'legal_form_code', 'source_version']) !== []) {
            throw new RuntimeException('Invalid or mixed French public organisation schema.');
        }
        $fields = [];
        foreach (['siren', 'siret', 'name', 'legal_form_code', 'source_version'] as $key) {
            $field = $record[$key] ?? null;
            if (! is_string($field) || $field === '') {
                throw new RuntimeException('French organisation facts must be nonempty strings.');
            }
            $fields[$key] = $field;
        }
        $identity = self::IDENTITIES[$fields['siret']] ?? null;
        if ($identity === null || ! in_array($value, [$fields['siren'], $fields['siret']], true)
            || $fields['siren'] !== $identity[0] || $fields['name'] !== $identity[1]
            || $fields['legal_form_code'] !== $identity[2] || ($row['source_url'] ?? null) !== $identity[3]) {
            throw new RuntimeException('French legal-unit, establishment or source correspondence is invalid.');
        }
        self::utc($row['retrieved'] ?? null);

        return ['authority' => 'insee-sirene-public', 'source_url' => $identity[3],
            'retrieved' => $row['retrieved'], 'insee' => $fields];
    }

    private static function utc(mixed $value): DateTimeImmutable
    {
        if (! is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}Z\z/D', $value) !== 1) {
            throw new RuntimeException('French evidence requires complete UTC timestamps with six fractional digits.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i:s.u\Z') !== $value) {
            throw new RuntimeException('French evidence has an invalid UTC calendar timestamp.');
        }

        return $date;
    }
}
