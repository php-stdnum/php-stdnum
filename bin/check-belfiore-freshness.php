#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * Freshness gate for the Belfiore comuni snapshot. Re-fetches the live
 * Agenzia T4 table and diffs it against the committed
 * resources/it/belfiore.comuni.tsv, reporting codes the authority has ADDED or
 * REMOVED since the snapshot was pinned.
 *
 * Exit codes:
 *   0  in sync, OR the upstream was unreachable (never fail CI on an outage)
 *   1  drift detected — the snapshot should be refreshed (fetch + regenerate)
 *
 * The esteri (Z) snapshot is refreshed separately (ISTAT Situas report 469);
 * foreign states change rarely, so this gate targets the volatile comuni table.
 *
 * Usage: php bin/check-belfiore-freshness.php
 */

require __DIR__.'/belfiore_t4.php';

$snapshotPath = dirname(__DIR__).'/resources/it/belfiore.comuni.tsv';
$snapshot = belfiore_read_tsv($snapshotPath);

try {
    $live = belfiore_t4_fetch_all();
} catch (Throwable $e) {
    fwrite(STDERR, 'Belfiore freshness: upstream T4 unreachable ('.$e->getMessage()."); skipping (not a failure).\n");
    exit(0);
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
    exit(0);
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
fwrite(STDERR, "Refresh: php bin/fetch-belfiore-comuni.php > resources/it/belfiore.comuni.tsv && \\\n");
fwrite(STDERR, "         php bin/generate-belfiore.php resources/it/belfiore.comuni.tsv resources/it/belfiore.esteri.tsv resources/it/belfiore.esteri-historical.tsv\n");
exit(1);
