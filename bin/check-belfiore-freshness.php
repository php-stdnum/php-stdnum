#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * Freshness gate for the Belfiore comuni snapshot. Re-fetches the live
 * Agenzia T4 table and diffs it against the committed
 * resources/it/belfiore.comuni.tsv, reporting codes the authority has added,
 * removed or renamed since the snapshot was pinned.
 *
 * Exit codes:
 *   0  snapshot current
 *   1  confirmed drift
 *   2  T4 unavailable (inconclusive)
 *   3  invalid or incomplete T4 response
 *   4  local tool or snapshot failure
 *
 * The esteri (Z) snapshot is refreshed separately (ISTAT Situas report 469);
 * foreign states change rarely, so this gate targets the volatile comuni table.
 *
 * Usage: php bin/check-belfiore-freshness.php
 */

require __DIR__.'/belfiore_t4.php';

/** @param callable(): array<string,string> $fetch */
function belfiore_check_freshness(string $snapshotPath, callable $fetch): int
{
    try {
        $snapshot = belfiore_read_tsv($snapshotPath);
        $live = $fetch();
    } catch (BelfioreT4Unavailable $e) {
        fwrite(STDERR, 'Belfiore freshness: T4 unavailable ('.$e->getMessage()."); comparison inconclusive.\n");

        return 2;
    } catch (UnexpectedValueException $e) {
        fwrite(STDERR, 'Belfiore freshness: invalid T4 response ('.$e->getMessage().").\n");

        return 3;
    } catch (RuntimeException $e) {
        fwrite(STDERR, 'Belfiore freshness: local failure ('.$e->getMessage().").\n");

        return 4;
    }

    $added = array_diff_key($live, $snapshot);      // authority has these, snapshot does not
    $removed = array_diff_key($snapshot, $live);    // snapshot has these, authority dropped them
    $renamed = [];
    foreach (array_intersect_key($live, $snapshot) as $code => $name) {
        if ($snapshot[$code] !== $name) {
            $renamed[$code] = [$snapshot[$code], $name];
        }
    }

    if ($added === [] && $removed === [] && $renamed === []) {
        echo 'Belfiore comuni snapshot is current with Agenzia T4 ('.count($snapshot)." codes).\n";
        return 0;
    }

    fwrite(STDERR, "Belfiore comuni snapshot DRIFT vs live Agenzia T4:\n");
    fwrite(STDERR, '  added upstream:   '.count($added)."\n");
    foreach (array_slice($added, 0, 20, true) as $c => $n) {
        fwrite(STDERR, "    +{$c} {$n}\n");
    }
    fwrite(STDERR, '  removed upstream: '.count($removed)."\n");
    foreach (array_slice($removed, 0, 20, true) as $c => $n) {
        fwrite(STDERR, "    -{$c} {$n}\n");
    }
    fwrite(STDERR, '  renamed:          '.count($renamed)."\n");
    foreach (array_slice($renamed, 0, 20, true) as $c => $pair) {
        fwrite(STDERR, "    ~{$c} '{$pair[0]}' -> '{$pair[1]}'\n");
    }
    fwrite(STDERR, "Review a fresh snapshot from bin/fetch-belfiore-comuni.php before regenerating the table.\n");

    return 1;
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(belfiore_check_freshness(dirname(__DIR__).'/resources/it/belfiore.comuni.tsv', belfiore_t4_fetch_all(...)));
}
