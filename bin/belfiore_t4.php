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

final class BelfioreT4Unavailable extends RuntimeException
{
}

/**
 * Fetch one code-letter page and return its `code => denominazione` rows.
 *
 * @return array<string,string>
 */
function belfiore_t4_fetch_letter(string $letter): array
{
    if (! function_exists('curl_init')) {
        throw new RuntimeException('cURL is required to fetch T4');
    }
    if (! function_exists('mb_convert_encoding')) {
        throw new RuntimeException('mbstring is required to decode T4');
    }
    $ch = curl_init();
    if ($ch === false || ! curl_setopt_array($ch, [
        CURLOPT_URL => BELFIORE_T4_URL,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['ArcName' => '00T4', 'lettera' => $letter]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_USERAGENT => 'php-stdnum belfiore importer (official T4 refresh)',
    ])) {
        throw new RuntimeException('could not configure the local cURL handle');
    }
    $html = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($html === false) {
        $error = curl_errno($ch);
        $detail = "letter {$letter}: ".curl_error($ch);
        if (in_array($error, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_OPERATION_TIMEDOUT, CURLE_SEND_ERROR, CURLE_RECV_ERROR, CURLE_GOT_NOTHING], true)) {
            throw new BelfioreT4Unavailable($detail);
        }
        if ($error === CURLE_PARTIAL_FILE) {
            throw new UnexpectedValueException($detail);
        }
        throw new RuntimeException("cURL error {$error} for {$detail}");
    }
    if ($status === 408 || $status === 429 || $status >= 500) {
        throw new BelfioreT4Unavailable("letter {$letter}: HTTP {$status}");
    }
    if ($status !== 200) {
        throw new UnexpectedValueException("letter {$letter}: unexpected HTTP {$status}");
    }

    return belfiore_t4_parse_letter($letter, (string) $html);
}

/** @return array<string,string> */
function belfiore_t4_parse_letter(string $letter, string $html): array
{
    $utf8 = mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');
    // A truncated page can contain many valid rows and look like mass removals.
    $header = '#<th\b[^>]*>\s*Codice Ente\s*</th>\s*<th\b[^>]*>\s*Denominazione\s*</th>\s*</tr>\s*</thead>\s*<tbody\b[^>]*>#i';
    $table = preg_split($header, $utf8, 2);
    $body = preg_split('#</tbody>\s*</table>#i', $table[1] ?? '', 2);
    if (! isset($body[1])) {
        throw new UnexpectedValueException("letter {$letter}: missing or incomplete municipality table");
    }
    $records = preg_split('#</tr\s*>#i', trim($body[0]));
    if ($records === false || array_pop($records) !== '' || $records === []) {
        throw new UnexpectedValueException("letter {$letter}: empty or incomplete municipality rows");
    }
    $rows = [];
    foreach ($records as $record) {
        if (! preg_match('#^\s*<tr\b[^>]*>\s*<td\b[^>]*>(.*?)</td>\s*<td\b[^>]*>(.*?)</td>\s*$#si', $record, $cells)
            || preg_match('#</?(?:td|tr)\b#i', $cells[1].$cells[2])) {
            throw new UnexpectedValueException("letter {$letter}: malformed municipality row");
        }
        $code = trim(strip_tags($cells[1]));
        $name = html_entity_decode(strip_tags($cells[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if (! preg_match('/\A[A-Z][0-9]{3}\z/', $code) || $code[0] !== $letter || $name === '' || isset($rows[$code])) {
            throw new UnexpectedValueException("letter {$letter}: invalid or duplicate municipality row");
        }
        $rows[$code] = $name;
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
        $all += belfiore_t4_fetch_letter($letter);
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
        if (count($parts) !== 2 || ! preg_match('/\A[A-ILM][0-9]{3}\z/', $parts[0]) || trim($parts[1]) === '' || isset($map[$parts[0]])) {
            throw new RuntimeException('invalid or duplicate row in the local comuni snapshot');
        }
        $map[$parts[0]] = trim($parts[1]);
    }
    if ($map === []) {
        throw new RuntimeException('empty local comuni snapshot');
    }

    return $map;
}
