<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * Shared helper for the Belfiore comuni pipeline: fetch the Agenzia delle
 * Entrate *Tabella dei codici catastali dei comuni* (T4) from the official
 * endpoint and parse it into a `code => denominazione` map.
 *
 * Used by bin/fetch-belfiore-comuni.php (snapshot) and
 * bin/check-belfiore-freshness.php (drift gate) so both speak to T4 identically.
 */

const BELFIORE_T4_URL = 'https://www1.agenziaentrate.gov.it/servizi/codici/ricerca/VisualizzaTabella.php?ArcName=00T4';

// T4 "lettera" filters by CODE first letter. Italian catastale codes use the
// Italian alphabet only: A-I, L, M (no J, K, and nothing past M — those pages
// are empty). Foreign states (Z) are a separate, non-T4 source.
const BELFIORE_T4_LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'L', 'M'];

/**
 * Fetch one code-letter page and return its `code => denominazione` rows.
 *
 * @return array<string,string>
 */
function belfiore_t4_fetch_letter(string $letter): array
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => BELFIORE_T4_URL,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['ArcName' => '00T4', 'lettera' => $letter]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_USERAGENT => 'php-stdnum belfiore importer (official T4 refresh)',
    ]);
    $html = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);

    if ($html === false || $status !== 200) {
        throw new RuntimeException("T4 fetch failed for letter {$letter}: http={$status} {$err}");
    }

    $utf8 = mb_convert_encoding((string) $html, 'UTF-8', 'ISO-8859-1');

    $rows = [];
    if (preg_match_all('#<tr[^>]*>(.*?)</tr>#si', $utf8, $trs)) {
        foreach ($trs[1] as $tr) {
            if (! preg_match_all('#<td[^>]*>(.*?)</td>#si', $tr, $tds)) {
                continue;
            }
            $cells = [];
            foreach ($tds[1] as $cell) {
                $text = trim(html_entity_decode(strip_tags($cell), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $text = trim((string) preg_replace('/\s+/u', ' ', $text));
                if ($text !== '') {
                    $cells[] = $text;
                }
            }
            if (count($cells) >= 2 && preg_match('/\A[A-Z][0-9]{3}\z/', $cells[0]) === 1) {
                $rows[$cells[0]] = $cells[1];
            }
        }
    }

    if ($rows === []) {
        throw new RuntimeException("T4 letter {$letter}: no rows parsed (endpoint markup may have changed)");
    }

    return $rows;
}

/**
 * Fetch the whole comuni table (all code letters).
 *
 * @return array<string,string> code => denominazione, ksort-ed
 */
function belfiore_t4_fetch_all(): array
{
    $all = [];
    foreach (BELFIORE_T4_LETTERS as $letter) {
        foreach (belfiore_t4_fetch_letter($letter) as $code => $name) {
            if (isset($all[$code]) && $all[$code] !== $name) {
                throw new RuntimeException("duplicate code {$code} with differing names: '{$all[$code]}' vs '{$name}'");
            }
            $all[$code] = $name;
        }
        fwrite(STDERR, "fetched {$letter}\n");
    }
    ksort($all);

    return $all;
}

/**
 * Read a `code<TAB>denominazione` snapshot TSV (skipping `#` provenance lines).
 *
 * @return array<string,string>
 */
function belfiore_read_tsv(string $path): array
{
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException("cannot read {$path}");
    }
    $map = [];
    foreach ($lines as $line) {
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $parts = explode("\t", $line);
        if (count($parts) === 2) {
            $map[trim($parts[0])] = trim($parts[1]);
        }
    }

    return $map;
}
