#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * Regenerate resources/it/belfiore.php — the Belfiore (codice catastale) →
 * place-name map used to validate and decode the place field of a Codice
 * Fiscale.
 *
 * Input is one or more INERT TSV snapshots (never executable PHP): each is a
 * `code<TAB>denominazione` table with `#`-prefixed provenance header lines. The
 * two snapshots are:
 *   - resources/it/belfiore.comuni.tsv  (Agenzia delle Entrate T4, comuni)
 *   - resources/it/belfiore.esteri.tsv  (ISTAT/Agenzia, stati esteri, Z-codes)
 * produced by `bin/fetch-belfiore-comuni.php` and the esteri refresh procedure
 * (see the Italian source reference).
 *
 * The generator refuses malformed, out-of-domain or conflicting rows, so a
 * corrupt source can never silently poison the table. It does NOT execute its
 * input (closing the "generator requires its source as PHP" hole).
 *
 * The generated PHP is written to STDOUT (redirect it to the resource), so the
 * tool is a pure function of its inputs and testable without clobbering.
 *
 * Usage:
 *   php bin/generate-belfiore.php \
 *     resources/it/belfiore.comuni.tsv \
 *     resources/it/belfiore.esteri.tsv \
 *     resources/it/belfiore.esteri-historical.tsv \
 *     > resources/it/belfiore.php
 */

if ($argc < 2) {
    fwrite(STDERR, "usage: php bin/generate-belfiore.php <snapshot.tsv> [<snapshot.tsv> ...]\n");
    exit(2);
}

/** @var array<string,string> $map */
$map = [];
/** @var list<string> $provenance */
$provenance = [];

foreach (array_slice($argv, 1) as $path) {
    if (! is_file($path)) {
        fwrite(STDERR, "not a file: {$path}\n");
        exit(2);
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        fwrite(STDERR, "cannot read: {$path}\n");
        exit(2);
    }

    $rows = 0;
    foreach ($lines as $n => $line) {
        if ($line === '') {
            continue;
        }
        if ($line[0] === '#') {
            $provenance[] = ltrim(substr($line, 1));

            continue;
        }

        $parts = explode("\t", $line);
        if (count($parts) !== 2) {
            fwrite(STDERR, sprintf("%s:%d malformed row (need code<TAB>name): %s\n", $path, $n + 1, $line));
            exit(1);
        }
        [$code, $name] = $parts;
        $code = trim($code);
        $name = trim($name);

        if (preg_match('/\A[A-Z][0-9]{3}\z/', $code) !== 1) {
            fwrite(STDERR, sprintf("%s:%d out-of-domain code %s\n", $path, $n + 1, $code));
            exit(1);
        }
        if ($name === '') {
            fwrite(STDERR, sprintf("%s:%d empty name for %s\n", $path, $n + 1, $code));
            exit(1);
        }
        if (isset($map[$code]) && $map[$code] !== $name) {
            fwrite(STDERR, sprintf("%s:%d conflicting name for %s: '%s' vs '%s'\n", $path, $n + 1, $code, $map[$code], $name));
            exit(1);
        }

        $map[$code] = $name;
        ++$rows;
    }

    fwrite(STDERR, "{$path}: {$rows} codes\n");
}

if ($map === []) {
    fwrite(STDERR, "no codes parsed from any snapshot\n");
    exit(1);
}

ksort($map);

$provenanceBlock = '';
foreach ($provenance as $line) {
    $provenanceBlock .= ' * '.rtrim($line)."\n";
}

$body = '';
foreach ($map as $code => $name) {
    $body .= '    '.var_export($code, true).' => '.var_export($name, true).",\n";
}

$total = count($map);
$licenseHeader = 'SPDX-'.'License-Identifier: MIT AND CC-BY-4.0 AND LicenseRef-AdE-T4';
$header = <<<PHP
<?php

declare(strict_types=1);

/*
 * {$licenseHeader}
 */

/*
 * Belfiore (codice catastale) → place-name map for the Italian Codice Fiscale.
 *
 * GENERATED FILE — do not edit by hand. Regenerate from the official-data
 * snapshots with `php bin/generate-belfiore.php <snapshot.tsv> ...`.
 *
 * {$total} codes. The bulk is official-authority data — Agenzia delle Entrate T4
 * (comuni) + ISTAT (foreign-state Codice AT). A small set of pre-1990 ceased
 * foreign states carries no machine-readable official source and is retained
 * from prior data (reducktion/socrates ItalyRegionsList, MIT — see NOTICE). The
 * table is CUMULATIVE: it retains abolished/merged comuni and suppressed foreign
 * states so a person keeps the place code recorded in their fiscal code.
 * Provenance of the source snapshots:
 *
{$provenanceBlock} *
 * @return array<string, string>
 */

return [

PHP;

$map = $header.$body."];\n";
if (fwrite(STDOUT, $map) !== strlen($map) || ! fflush(STDOUT)) {
    fwrite(STDERR, "could not write the map to stdout\n");
    exit(1);
}

fwrite(STDERR, "Belfiore map generated: {$total} codes\n");
