#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * Fetch the Agenzia delle Entrate *Tabella dei codici catastali dei comuni*
 * (T4) from the official endpoint and write an inert TSV snapshot to stdout.
 * The generated snapshot (resources/it/belfiore.comuni.tsv) is DATA consumed by
 * bin/generate-belfiore.php — never executed. Foreign states (Z-codes) are a
 * separate, non-T4 source (resources/it/belfiore.esteri*.tsv).
 *
 * Usage:
 *   php bin/fetch-belfiore-comuni.php > resources/it/belfiore.comuni.tsv
 *
 * On any per-letter failure it aborts non-zero and writes nothing to stdout, so
 * a partial fetch can never be mistaken for a complete snapshot.
 */

require __DIR__.'/belfiore_t4.php';

try {
    $all = belfiore_t4_fetch_all();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}

$date = gmdate('Y-m-d');
$snapshot = "# Belfiore comuni snapshot — Agenzia delle Entrate Tabella T4 (codici catastali dei comuni)\n"
    .'# source: '.BELFIORE_T4_URL."\n"
    ."# retrieved: {$date} (UTC)\n"
    ."# cumulative: includes current and abolished/merged comuni; foreign states (Z) are a separate snapshot\n"
    ."# columns: code<TAB>denominazione\n";
foreach ($all as $code => $name) {
    $snapshot .= $code."\t".$name."\n";
}
// Written whole and checked: a failed write is not a snapshot.
if (fwrite(STDOUT, $snapshot) !== strlen($snapshot) || ! fflush(STDOUT)) {
    fwrite(STDERR, "could not write the snapshot to stdout\n");
    exit(1);
}
fwrite(STDERR, 'total comuni codes: '.count($all)."\n");
