<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

/**
 * Builds the IE reality corpus: Irish VAT numbers of legal entities, each found
 * printed somewhere public and each confirmed by VIES on the day it was asked.
 *
 * Source URLs and retrieval dates accompany each observation. Public fixtures
 * use only sources with recorded reuse terms.
 *
 * Two filters, both conservative, both applied BEFORE anything is written:
 *
 *   - **the holder must be a legal entity or a public body**, by the name the
 *     source prints and again by the name VIES returns. An Irish sole trader's VAT
 *     number is derived from a PPSN; a name that does not state a legal form is
 *     dropped, never kept "probably";
 *   - **VIES must confirm it**: `isValid: true`, `userError: VALID`. A negative is
 *     dropped; a non-answer (`MS_UNAVAILABLE`, …) is counted as indeterminate and
 *     dropped, never read as either.
 *
 * And one deliberately NOT applied: the number's SHAPE. Anything that could be an
 * Irish VAT number is sent to VIES, because a shape filter written from the
 * validator's own rules would hide the one thing this corpus exists to find — a
 * real number the validator rejects. `IE\Vat` is not consulted here at all.
 */
final class IrishVatHarvest
{
    /**
     * A holder name that states a legal form or a public body. Words like SERVICES
     * or SOLUTIONS do not qualify: a sole trader can trade under them, and an Irish
     * sole trader's VAT number is derived from a PPSN.
     */
    private const LEGAL_ENTITY = '/\b(LIMITED|LTD|DAC|D\.A\.C|PLC|P\.L\.C|UC|U\.C|ULC|CLG|C\.L\.G|TEORANTA|TEO|CPT|DESIGNATED ACTIVITY COMPANY|UNLIMITED COMPANY|SARL|S\.A\.R\.L|GMBH|B\.V|BV|AG|S\.A|SPA|S\.P\.A|INC|LLC|LLP|CORPORATION|COUNTY COUNCIL|CITY COUNCIL|UNIVERSITY|INSTITUTE OF TECHNOLOGY|HEALTH SERVICE EXECUTIVE|DEPARTMENT OF|EDUCATION AND TRAINING BOARD|AN GARDA|OFFICE OF PUBLIC WORKS|REVENUE COMMISSIONERS)\b/i';

    /** Loose enough for Revenue's `[0-9]{7,8}[A-W][A-ITWXZ]?` and the old `9X99999X`. */
    private const PLAUSIBLE = '/^(?=(?:\D*\d){5})[0-9A-Z+*]{7,11}$/';

    /** VIES `userError` values that mean the register did not answer. */
    private const NON_ANSWERS = ['MS_UNAVAILABLE', 'MS_MAX_CONCURRENT_REQ', 'TIMEOUT', 'SERVICE_UNAVAILABLE', 'GLOBAL_MAX_CONCURRENT_REQ'];

    /**
     * Whether a holder's name, as a source or VIES prints it, names a legal entity or
     * a public body. Deliberately conservative: a name that does not say is dropped.
     */
    public static function namesALegalEntity(string $name): bool
    {
        return preg_match(self::LEGAL_ENTITY, $name) === 1;
    }

    /**
     * Pure: the candidates and VIES are passed in, so every screen below can be
     * shown to discriminate without the network (tests/Reality/IrishVatHarvestTest.php).
     *
     * @param  array<string, array{source_url: string, retrieved: string, name?: string, note?: string}>  $carried  candidates whose provenance is already recorded
     * @param  callable(string): (array<string, mixed>|null)  $vies  {@see ViesProbe::reply()} for an Irish number
     * @return array{evidence: array<string, array{source_url: string, retrieved: string, vies: array<string, scalar|null>, note?: string}>, counts: array<string, int>}
     */
    public static function build(array $carried, callable $vies, string $today): array
    {
        $counts = [
            'carried' => 0,
            'carried_name_not_a_legal_entity' => 0,
            'implausible' => 0,
            'asked' => 0,
            'vies_indeterminate' => 0,
            'vies_not_registered' => 0,
            'vies_name_not_a_legal_entity' => 0,
            'kept' => 0,
        ];

        /** @var array<string, array{source_url: string, retrieved: string, name?: string, note?: string}> $candidates */
        $candidates = [];
        foreach ($carried as $number => $row) {
            $counts['carried']++;
            if (isset($row['name']) && ! self::namesALegalEntity($row['name'])) {
                $counts['carried_name_not_a_legal_entity']++;

                continue;
            }
            $candidates[(string) $number] = $row;
        }
        ksort($candidates, SORT_STRING);

        $evidence = [];
        foreach ($candidates as $number => $row) {
            $number = (string) $number;
            if (preg_match(self::PLAUSIBLE, $number) !== 1) {
                $counts['implausible']++;

                continue;
            }

            $counts['asked']++;
            $reply = $vies($number);
            $error = is_array($reply) ? ($reply['userError'] ?? null) : null;
            if ($reply === null || in_array($error, self::NON_ANSWERS, true)) {
                $counts['vies_indeterminate']++;

                continue;
            }
            if (($reply['isValid'] ?? null) !== true || $error !== 'VALID') {
                $counts['vies_not_registered']++;

                continue;
            }

            $name = is_string($reply['name'] ?? null) ? trim($reply['name']) : '';
            $withheld = $name === '' || $name === '---';
            $sourceName = $row['name'] ?? '';
            if ($withheld ? ! self::namesALegalEntity($sourceName) : ! self::namesALegalEntity($name)) {
                $counts['vies_name_not_a_legal_entity']++;

                continue;
            }

            $entry = [
                'source_url' => $row['source_url'],
                'retrieved' => $row['retrieved'],
                'vies' => [
                    'isValid' => true,
                    'userError' => 'VALID',
                    'requestDate' => is_string($reply['requestDate'] ?? null) ? $reply['requestDate'] : null,
                ],
            ];
            if (isset($row['note'])) {
                $entry['note'] = $row['note'];
            }
            $evidence[$number] = $entry;
            $counts['kept']++;
        }

        return ['evidence' => $evidence, 'counts' => $counts];
    }

    /**
     * The corpus a harvest supports, with its provenance written from the run's
     * own counts — never transcribed by hand into a `method` sentence.
     *
     * @param  array{evidence: array<string, array{source_url: string, retrieved: string, vies: array<string, scalar|null>, note?: string}>, counts: array<string, int>}  $harvest
     */
    public static function toCorpus(array $harvest, string $today, int $supplied): RealityCorpus
    {
        $c = $harvest['counts'];
        $values = array_map('strval', array_keys($harvest['evidence']));
        sort($values, SORT_STRING);

        return new RealityCorpus(
            \Stdnum\IE\Vat::class,
            'IE',
            RealityCorpus::EXPECT_ISSUED,
            [
                'authority' => 'EU VIES (European Commission facade over each member state VAT register)',
                'endpoint' => 'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/IE/vat/{number}',
                'fetched' => $today,
                'method' => sprintf(
                    'Built by `bin/reality-check --refresh-ie` (tests/Reality/IrishVatHarvest.php). Candidates: %d carried from this corpus or supplied with their source (%d dropped because the name the source prints states no legal form). Every candidate that could be an Irish VAT number was asked of live EU VIES -- no shape filter, and IE\\Vat was not consulted: %d asked, %d not registered, %d indeterminate (dropped, read neither way), %d dropped because the name VIES returned states no legal form, %d implausible. %d kept; each value\'s `evidence` row records where it was found printed, when, and the VIES reply.',
                    $c['carried'],
                    $c['carried_name_not_a_legal_entity'],
                    $c['asked'],
                    $c['vies_not_registered'],
                    $c['vies_indeterminate'],
                    $c['vies_name_not_a_legal_entity'],
                    $c['implausible'],
                    $c['kept'],
                ),
                'personal_data' => 'Legal entities and public bodies only. An Irish sole trader\'s VAT number is derived from the holder\'s PPSN, so a candidate was kept only when the name its source prints and the name VIES returns both state a legal form (LIMITED, DAC, PLC, UC, CLG, TEORANTA, a foreign company form) or a public body; anything else was dropped before it was written anywhere. Trader names were used for that screen only and are not committed.',
                'census' => self::census($values),
                'supplied_candidates' => (string) $supplied,
                'adjudication' => 'Each value was confirmed by EU VIES (European Commission facade over each member state VAT register) as a live registration on the date its evidence row records, by the method recorded above; the validator must therefore accept all of them, and a rejection is a false negative in the rule that caused it. No further inference is drawn: an authority saying a number is registered says nothing about numbers it does not list -- a letter absent from the census is unobserved, not shown never to be issued.',
            ],
            $values,
            null,
            $harvest['evidence'],
        );
    }

    /**
     * What a list of values holds, by length, and the second letter of the
     * nine-character ones: the corpus's `census`, written from its values so that it
     * describes the file it sits in.
     *
     * @param  list<string>  $values
     */
    public static function census(array $values): string
    {
        $lengths = [];
        $second = [];
        foreach ($values as $value) {
            $lengths[strlen($value)] = ($lengths[strlen($value)] ?? 0) + 1;
            if (strlen($value) === 9 && ctype_digit(substr($value, 0, 7))) {
                $second[$value[8]] = ($second[$value[8]] ?? 0) + 1;
            }
        }
        ksort($lengths);
        ksort($second);
        $census = implode(', ', array_map(static fn (int $len, int $n): string => "{$n} of {$len} characters", array_keys($lengths), $lengths));
        $letters = implode(', ', array_map(static fn (string $l, int $n): string => "{$l}={$n}", array_keys($second), $second));

        return sprintf('%d values: %s. Second letter of the 9-character (seven digits, check letter, second letter) values: %s.', count($values), $census, $letters === '' ? 'none' : $letters);
    }
}
