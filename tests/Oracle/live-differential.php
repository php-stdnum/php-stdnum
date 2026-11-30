<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * On-demand live differential harness (NOT part of the CI test run).
 *
 * Runs the port and the reference oracle(s) against a set of inputs and prints
 * both verdicts, to investigate divergences and to adjudicate rows for the
 * committed fixture corpora under tests/Oracle/fixtures/. It writes nothing: a
 * corpus row is written by hand. The reference implementations are dev-only and
 * NEVER vendored, linked, or shipped:
 *
 *   python-stdnum (LGPL): supplied via a local clone, invoked out-of-process so
 *   its copyleft never reaches this MIT package. Point at it with an env var:
 *     PYTHON_STDNUM_PATH=/path/to/python-stdnum \
 *       php tests/Oracle/live-differential.php ro-cnp 1700925806693 5990615416691
 *
 * Reference config (override via env): ORACLE_NOW (default 2026-06-15). (The
 * former ORACLE_ALLOW_NIF switch is gone with the CNP's allowNif option; the S=9
 * NIF is Stdnum\RO\Nif, Individual tax number (NIF) and CNP districts.)
 *
 * Authority hierarchy on any divergence:
 *   published official example > multi-oracle agreement > single oracle > own impl.
 * When the oracles disagree, read the primary spec — do not fit to an oracle.
 * A non-zero exit means at least one input diverged (signal to adjudicate).
 *
 * Usage:
 *   php tests/Oracle/live-differential.php ro-cnp <input> [<input> ...]
 */

use Stdnum\AT\InvalidVatException as InvalidAtVatException;
use Stdnum\AT\Vat as AtVat;
use Stdnum\BE\InvalidVatException as InvalidBeVatException;
use Stdnum\BE\Vat as BeVat;
use Stdnum\BG\InvalidVatException as InvalidBgVatException;
use Stdnum\BG\Vat as BgVat;
use Stdnum\CY\InvalidVatException as InvalidCyVatException;
use Stdnum\CY\Vat as CyVat;
use Stdnum\CZ\InvalidVatException as InvalidCzVatException;
use Stdnum\CZ\Vat as CzVat;
use Stdnum\DE\InvalidVatException as InvalidDeVatException;
use Stdnum\DE\Vat as DeVat;
use Stdnum\DK\InvalidVatException as InvalidDkVatException;
use Stdnum\DK\Vat as DkVat;
use Stdnum\EE\InvalidVatException as InvalidEeVatException;
use Stdnum\EE\Vat as EeVat;
use Stdnum\ES\InvalidVatException as InvalidEsVatException;
use Stdnum\ES\Vat as EsVat;
use Stdnum\EU\InvalidVatException as InvalidEuVatException;
use Stdnum\EU\Vat as EuVat;
use Stdnum\FI\InvalidVatException as InvalidFiVatException;
use Stdnum\FI\Vat as FiVat;
use Stdnum\FR\InvalidVatException as InvalidFrVatException;
use Stdnum\FR\Vat as FrVat;
use Stdnum\GR\InvalidVatException as InvalidGrVatException;
use Stdnum\GR\Vat as GrVat;
use Stdnum\HR\InvalidVatException as InvalidHrVatException;
use Stdnum\HR\Vat as HrVat;
use Stdnum\HU\InvalidVatException as InvalidHuVatException;
use Stdnum\HU\Vat as HuVat;
use Stdnum\IE\InvalidVatException as InvalidIeVatException;
use Stdnum\IE\Vat as IeVat;
use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\IT\CodiceFiscale\Exception\InvalidCodiceFiscaleException;
use Stdnum\IT\PartitaIva\Exception\InvalidPartitaIvaException;
use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\LT\InvalidVatException as InvalidLtVatException;
use Stdnum\LT\Vat as LtVat;
use Stdnum\LU\InvalidVatException as InvalidLuVatException;
use Stdnum\LU\Vat as LuVat;
use Stdnum\LV\InvalidVatException as InvalidLvVatException;
use Stdnum\LV\Vat as LvVat;
use Stdnum\MT\InvalidVatException as InvalidMtVatException;
use Stdnum\MT\Vat as MtVat;
use Stdnum\NL\InvalidVatException as InvalidNlVatException;
use Stdnum\NL\Vat as NlVat;
use Stdnum\PL\InvalidVatException as InvalidPlVatException;
use Stdnum\PL\Pesel\Exception\InvalidPeselException;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\PL\Vat as PlVat;
use Stdnum\PT\InvalidVatException as InvalidPtVatException;
use Stdnum\PT\Vat as PtVat;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Exception\InvalidCnpException;
use Stdnum\RO\InvalidVatException as InvalidRoVatException;
use Stdnum\RO\Vat as RoVat;
use Stdnum\SE\InvalidVatException as InvalidSeVatException;
use Stdnum\SE\Vat as SeVat;
use Stdnum\SI\InvalidVatException as InvalidSiVatException;
use Stdnum\SI\Vat as SiVat;
use Stdnum\SK\InvalidVatException as InvalidSkVatException;
use Stdnum\SK\Vat as SkVat;

if (\PHP_SAPI !== 'cli' || realpath($argv[0] ?? '') !== __FILE__) {
    return; // Loaded for test discovery, not executed directly: do nothing.
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

/** @var list<string> $args */
$args = array_values(array_filter(
    is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [],
    is_string(...),
));

$type = $args[1] ?? '';
$inputs = array_slice($args, 2);

$known = ['ro-cnp', 'pl-pesel', 'it-cf', 'it-iva', 'de-vat', 'eu-vat', 'pl-vat', 'nl-vat', 'fr-vat', 'es-vat', 'ro-vat', 'be-vat', 'se-vat', 'at-vat', 'pt-vat', 'fi-vat', 'dk-vat', 'gr-vat', 'ie-vat', 'cz-vat', 'hu-vat', 'sk-vat', 'si-vat', 'hr-vat', 'bg-vat', 'ee-vat', 'mt-vat', 'cy-vat', 'lv-vat', 'lt-vat', 'lu-vat'];
if ($inputs === [] || ! in_array($type, $known, true)) {
    fwrite(STDERR, "Usage: PYTHON_STDNUM_PATH=<clone> php tests/Oracle/live-differential.php <ro-cnp|pl-pesel|it-cf|it-iva|de-vat|eu-vat|pl-vat|nl-vat|fr-vat|es-vat|ro-vat|be-vat|se-vat|at-vat|pt-vat|fi-vat|dk-vat|gr-vat|ie-vat|cz-vat|hu-vat|sk-vat|si-vat|hr-vat|bg-vat|ee-vat|mt-vat|cy-vat|lv-vat|lt-vat|lu-vat> <input> [<input> ...]\n");
    exit(2);
}

if ($type === 'ro-cnp') {
    exit(runRoCnpDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'pl-pesel') {
    exit(runPlPeselDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'it-cf') {
    exit(runItCfDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'it-iva') {
    exit(runItIvaDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'de-vat') {
    exit(runDeVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'eu-vat') {
    exit(runEuVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'pl-vat') {
    exit(runPlVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'nl-vat') {
    exit(runNlVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'fr-vat') {
    exit(runFrVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'es-vat') {
    exit(runEsVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'ro-vat') {
    exit(runRoVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'be-vat') {
    exit(runBeVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'se-vat') {
    exit(runSeVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'at-vat') {
    exit(runAtVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'pt-vat') {
    exit(runPtVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'fi-vat') {
    exit(runFiVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'dk-vat') {
    exit(runDkVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'gr-vat') {
    exit(runGrVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'ie-vat') {
    exit(runIeVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'cz-vat') {
    exit(runCzVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'hu-vat') {
    exit(runHuVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'sk-vat') {
    exit(runSkVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'si-vat') {
    exit(runSiVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'hr-vat') {
    exit(runHrVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'bg-vat') {
    exit(runBgVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'ee-vat') {
    exit(runEeVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'mt-vat') {
    exit(runMtVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'cy-vat') {
    exit(runCyVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'lv-vat') {
    exit(runLvVatDifferential($inputs) > 0 ? 1 : 0);
}

if ($type === 'lt-vat') {
    exit(runLtVatDifferential($inputs) > 0 ? 1 : 0);
}

exit(runLuVatDifferential($inputs) > 0 ? 1 : 0);

/**
 * @param list<string> $inputs
 */
function runRoCnpDifferential(array $inputs): int
{
    $nowRaw = getenv('ORACLE_NOW');
    $now = new DateTimeImmutable(
        is_string($nowRaw) && $nowRaw !== '' ? $nowRaw : '2026-06-15',
        new DateTimeZone('UTC'),
    );
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf(
        "config: now=%s\n\n%-15s %-24s %-10s %s\n",
        $now->format('Y-m-d'),
        'input',
        'port',
        'python',
        'diff',
    ));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portVerdict($input, $now);
        $python = $pyPath === null ? 'n/a' : pythonVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-15s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portVerdict(string $cnp, DateTimeImmutable $now): string
{
    try {
        new Cnp($cnp, $now);

        return 'VALID';
    } catch (InvalidCnpException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function portValidity(string $portVerdict): string
{
    return $portVerdict === 'VALID' ? 'VALID' : 'invalid';
}

function pythonVerdict(string $cnp, string $pyPath): string
{
    if (preg_match('/\A[0-9]{1,20}\z/', $cnp) !== 1) {
        return 'skip'; // Only digit strings reach the oracle; keeps the call safe.
    }

    $script = "from stdnum.ro import cnp\nprint('VALID' if cnp.is_valid('".$cnp."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runPlPeselDifferential(array $inputs): int
{
    $nowRaw = getenv('ORACLE_NOW');
    $now = new DateTimeImmutable(
        is_string($nowRaw) && $nowRaw !== '' ? $nowRaw : '2026-06-15',
        new DateTimeZone('UTC'),
    );

    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf(
        "config: now=%s\n\n%-15s %-24s %-10s %s\n",
        $now->format('Y-m-d'),
        'input',
        'port',
        'python',
        'diff',
    ));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portPeselVerdict($input, $now);
        $python = $pyPath === null ? 'n/a' : pythonPeselVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-15s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portPeselVerdict(string $pesel, DateTimeImmutable $now): string
{
    try {
        new Pesel($pesel, $now);

        return 'VALID';
    } catch (InvalidPeselException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonPeselVerdict(string $pesel, string $pyPath): string
{
    if (preg_match('/\A[0-9]{1,20}\z/', $pesel) !== 1) {
        return 'skip'; // Only digit strings reach the oracle; keeps the call safe.
    }

    $script = "from stdnum.pl import pesel\nprint('VALID' if pesel.is_valid('".$pesel."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runItCfDifferential(array $inputs): int
{
    $nowRaw = getenv('ORACLE_NOW');
    $now = new DateTimeImmutable(
        is_string($nowRaw) && $nowRaw !== '' ? $nowRaw : '2026-06-15',
        new DateTimeZone('UTC'),
    );

    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf(
        "config: now=%s\n\n%-20s %-24s %-10s %s\n",
        $now->format('Y-m-d'),
        'input',
        'port',
        'python',
        'diff',
    ));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portCfVerdict($input, $now);
        $python = $pyPath === null ? 'n/a' : pythonCfVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-20s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portCfVerdict(string $cf, DateTimeImmutable $now): string
{
    try {
        new CodiceFiscale($cf, $now);

        return 'VALID';
    } catch (InvalidCodiceFiscaleException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonCfVerdict(string $cf, string $pyPath): string
{
    // Codice Fiscale is alphanumeric: the oracle guard admits uppercase letters
    // and digits (not the digit-only guard the RO/PL numbers use).
    if (preg_match('/\A[A-Z0-9]{1,20}\z/', strtoupper($cf)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.it import codicefiscale as cf\nprint('VALID' if cf.is_valid('".strtoupper($cf)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runItIvaDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf(
        "%-20s %-24s %-10s %s\n",
        'input',
        'port',
        'python',
        'diff',
    ));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portIvaVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonIvaVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-20s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portIvaVerdict(string $iva): string
{
    try {
        new PartitaIva($iva);

        return 'VALID';
    } catch (InvalidPartitaIvaException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonIvaVerdict(string $iva, string $pyPath): string
{
    // Partita IVA input may carry an intracommunity IT prefix and separators;
    // the oracle's clean() strips them, so admit those characters too. The guard
    // still excludes anything that could break out of the single-quoted script.
    if (preg_match('/\A[A-Z0-9 :\-]{1,25}\z/', strtoupper($iva)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.it import iva\nprint('VALID' if iva.is_valid('".strtoupper($iva)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runDeVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-20s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portDeVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonDeVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-20s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portDeVatVerdict(string $vat): string
{
    try {
        new DeVat($vat);

        return 'VALID';
    } catch (InvalidDeVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonDeVatVerdict(string $vat, string $pyPath): string
{
    // A German VAT may carry a leading DE prefix and separators; the oracle's
    // clean() strips them, so admit those characters. The guard still excludes
    // anything that could break out of the single-quoted script.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.de import vat\nprint('VALID' if vat.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runEuVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-20s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portEuVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonEuVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-20s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portEuVatVerdict(string $vat): string
{
    try {
        new EuVat($vat);

        return 'VALID';
    } catch (InvalidEuVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonEuVatVerdict(string $vat, string $pyPath): string
{
    // An EU VAT is a two-letter prefix + national number, possibly with
    // separators; the oracle's clean() strips them. Admit those; the guard still
    // blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.eu import vat\nprint('VALID' if vat.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runPlVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portPlVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonPlVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portPlVatVerdict(string $vat): string
{
    try {
        new PlVat($vat);

        return 'VALID';
    } catch (InvalidPlVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonPlVatVerdict(string $vat, string $pyPath): string
{
    // A Polish NIP may carry a leading PL prefix and dash separators; the oracle's
    // clean() strips them. Admit those; the guard still blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.pl import nip\nprint('VALID' if nip.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runNlVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portNlVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonNlVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portNlVatVerdict(string $vat): string
{
    try {
        new NlVat($vat);

        return 'VALID';
    } catch (InvalidNlVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonNlVatVerdict(string $vat, string $pyPath): string
{
    // A Dutch btw-id may carry a leading NL prefix, the letter B and dot/dash/space
    // separators; the oracle's clean() strips them. Admit those; the guard still
    // blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.nl import btw\nprint('VALID' if btw.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runFrVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portFrVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonFrVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portFrVatVerdict(string $vat): string
{
    try {
        new FrVat($vat);

        return 'VALID';
    } catch (InvalidFrVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonFrVatVerdict(string $vat, string $pyPath): string
{
    // A French n° TVA may carry a leading FR prefix, an alphanumeric key and
    // dot/dash/space separators; the oracle's clean() strips them. Admit those;
    // the guard still blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.fr import tva\nprint('VALID' if tva.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runEsVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portEsVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonEsVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portEsVatVerdict(string $vat): string
{
    try {
        new EsVat($vat);

        return 'VALID';
    } catch (InvalidEsVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonEsVatVerdict(string $vat, string $pyPath): string
{
    // A Spanish NIF may carry a leading ES prefix, letters at either end and
    // dash/space separators; the oracle's clean() strips them. Admit those; the
    // guard still blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.es import nif\nprint('VALID' if nif.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runRoVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portRoVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonRoVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portRoVatVerdict(string $vat): string
{
    try {
        new RoVat($vat);

        return 'VALID';
    } catch (InvalidRoVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonRoVatVerdict(string $vat, string $pyPath): string
{
    // A Romanian CIF/CUI may carry a leading RO prefix and dash/space separators;
    // the oracle's clean() strips them. Admit those; the guard still blocks
    // shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.ro import cf\nprint('VALID' if cf.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runBeVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portBeVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonBeVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portBeVatVerdict(string $vat): string
{
    try {
        new BeVat($vat);

        return 'VALID';
    } catch (InvalidBeVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonBeVatVerdict(string $vat, string $pyPath): string
{
    // A Belgian enterprise number may carry a leading BE prefix, the (0) written
    // convention and dot/slash/dash/space separators; the oracle's clean() strips
    // them. Admit those; the guard still blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .()\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.be import vat\nprint('VALID' if vat.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runSeVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portSeVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonSeVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portSeVatVerdict(string $vat): string
{
    try {
        new SeVat($vat);

        return 'VALID';
    } catch (InvalidSeVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonSeVatVerdict(string $vat, string $pyPath): string
{
    // A Swedish momsregistreringsnummer may carry a leading SE prefix and
    // dot/dash/space separators; the oracle's clean() strips them. Admit those;
    // the guard still blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.se import vat\nprint('VALID' if vat.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runAtVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portAtVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonAtVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portAtVatVerdict(string $vat): string
{
    try {
        new AtVat($vat);

        return 'VALID';
    } catch (InvalidAtVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonAtVatVerdict(string $vat, string $pyPath): string
{
    // An Austrian UID may carry a leading AT prefix, the U literal and
    // dot/slash/dash/space separators; the oracle's clean() strips the
    // separators. Admit those; the guard still blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.at import uid\nprint('VALID' if uid.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runPtVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portPtVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonPtVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portPtVatVerdict(string $vat): string
{
    try {
        new PtVat($vat);

        return 'VALID';
    } catch (InvalidPtVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonPtVatVerdict(string $vat, string $pyPath): string
{
    // A Portuguese NIF may carry a leading PT prefix and dot/dash/space
    // separators; the oracle's clean() strips them. Admit those; the guard still
    // blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.pt import nif\nprint('VALID' if nif.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runFiVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portFiVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonFiVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portFiVatVerdict(string $vat): string
{
    try {
        new FiVat($vat);

        return 'VALID';
    } catch (InvalidFiVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonFiVatVerdict(string $vat, string $pyPath): string
{
    // A Finnish ALV number may carry a leading FI prefix and dash/space
    // separators; the oracle's clean() strips them. Admit those; the guard still
    // blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.fi import alv\nprint('VALID' if alv.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runDkVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portDkVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonDkVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portDkVatVerdict(string $vat): string
{
    try {
        new DkVat($vat);

        return 'VALID';
    } catch (InvalidDkVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonDkVatVerdict(string $vat, string $pyPath): string
{
    // A Danish CVR may carry a leading DK prefix and dot/dash/comma/slash/colon
    // separators; the oracle's clean() strips them. Admit those; the guard still
    // blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .,\/:\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.dk import cvr\nprint('VALID' if cvr.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runGrVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portGrVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonGrVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portGrVatVerdict(string $vat): string
{
    try {
        new GrVat($vat);

        return 'VALID';
    } catch (InvalidGrVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonGrVatVerdict(string $vat, string $pyPath): string
{
    // A Greek ΑΦΜ may carry a leading EL/GR prefix and dot/dash/slash/colon
    // separators; the oracle's clean() strips them. Admit those; the guard still
    // blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\/:\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.gr import vat\nprint('VALID' if vat.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runIeVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portIeVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonIeVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portIeVatVerdict(string $vat): string
{
    try {
        new IeVat($vat);

        return 'VALID';
    } catch (InvalidIeVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonIeVatVerdict(string $vat, string $pyPath): string
{
    // An Irish VAT may carry a leading IE prefix, letters, +/* symbols and
    // dash/space separators; the oracle's clean() strips the separators. Admit
    // those; the guard still blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 +*\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.ie import vat\nprint('VALID' if vat.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runCzVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portCzVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonCzVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portCzVatVerdict(string $vat): string
{
    // The RČ form applies future-birth-date rule against the current time; the four documented
    // divergences (CZ VAT) — dropped leading-9 rule, structure-only leading-6,
    // reason-only bad-date, and a future-dated RČ — surface here as DIVERGENCE.
    try {
        new CzVat($vat);

        return 'VALID';
    } catch (InvalidCzVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonCzVatVerdict(string $vat, string $pyPath): string
{
    // A Czech DIČ may carry a leading CZ prefix and the RČ slash plus
    // dot/dash/space separators; the oracle's clean() strips them. Admit those;
    // the guard still blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.cz import dic\nprint('VALID' if dic.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runHuVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portHuVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonHuVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portHuVatVerdict(string $vat): string
{
    try {
        new HuVat($vat);

        return 'VALID';
    } catch (InvalidHuVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonHuVatVerdict(string $vat, string $pyPath): string
{
    // A Hungarian ANUM may carry a leading HU prefix and dash/space/dot
    // separators; the oracle's clean() strips them. Admit those; the guard still
    // blocks shell-breaking input.
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.hu import anum\nprint('VALID' if anum.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runSkVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portSkVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonSkVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portSkVatVerdict(string $vat): string
{
    // The RČ branch applies future-birth-date rule against the current time; the documented
    // divergences (SK VAT) — dropped first-/third-digit gates and a
    // future-dated RČ — surface here as DIVERGENCE.
    try {
        new SkVat($vat);

        return 'VALID';
    } catch (InvalidSkVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonSkVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.sk import dph\nprint('VALID' if dph.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runSiVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portSiVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonSiVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portSiVatVerdict(string $vat): string
{
    try {
        new SiVat($vat);

        return 'VALID';
    } catch (InvalidSiVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonSiVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.si import ddv\nprint('VALID' if ddv.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runHrVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portHrVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonHrVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portHrVatVerdict(string $vat): string
{
    try {
        new HrVat($vat);

        return 'VALID';
    } catch (InvalidHrVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonHrVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.hr import oib\nprint('VALID' if oib.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runBgVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portBgVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonBgVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portBgVatVerdict(string $vat): string
{
    try {
        new BgVat($vat);

        return 'VALID';
    } catch (InvalidBgVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonBgVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.bg import vat\nprint('VALID' if vat.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runEeVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portEeVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonEeVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portEeVatVerdict(string $vat): string
{
    try {
        new EeVat($vat);

        return 'VALID';
    } catch (InvalidEeVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonEeVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.ee import kmkr\nprint('VALID' if kmkr.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runMtVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portMtVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonMtVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portMtVatVerdict(string $vat): string
{
    try {
        new MtVat($vat);

        return 'VALID';
    } catch (InvalidMtVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonMtVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.mt import vat\nprint('VALID' if vat.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runCyVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portCyVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonCyVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portCyVatVerdict(string $vat): string
{
    try {
        new CyVat($vat);

        return 'VALID';
    } catch (InvalidCyVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonCyVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.cy import vat\nprint('VALID' if vat.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runLvVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portLvVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonLvVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portLvVatVerdict(string $vat): string
{
    try {
        new LvVat($vat);

        return 'VALID';
    } catch (InvalidLvVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonLvVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.lv import pvn\nprint('VALID' if pvn.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runLtVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portLtVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonLtVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portLtVatVerdict(string $vat): string
{
    try {
        new LtVat($vat);

        return 'VALID';
    } catch (InvalidLtVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonLtVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.lt import pvm\nprint('VALID' if pvm.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}

/**
 * @param list<string> $inputs
 */
function runLuVatDifferential(array $inputs): int
{
    $pyPathRaw = getenv('PYTHON_STDNUM_PATH');
    $pyPath = is_string($pyPathRaw) && $pyPathRaw !== '' ? $pyPathRaw : null;
    if ($pyPath === null) {
        fwrite(STDERR, "note: PYTHON_STDNUM_PATH not set — showing the port verdict only.\n");
    }

    fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", 'input', 'port', 'python', 'diff'));

    $diverged = 0;
    foreach ($inputs as $input) {
        $port = portLuVatVerdict($input);
        $python = $pyPath === null ? 'n/a' : pythonLuVatVerdict($input, $pyPath);
        $diff = ($python !== 'n/a' && $python !== 'skip' && $python !== portValidity($port)) ? 'DIVERGENCE' : '';
        if ($diff !== '') {
            $diverged++;
        }
        fwrite(STDOUT, sprintf("%-16s %-24s %-10s %s\n", $input, $port, $python, $diff));
    }

    return $diverged;
}

function portLuVatVerdict(string $vat): string
{
    try {
        new LuVat($vat);

        return 'VALID';
    } catch (InvalidLuVatException $e) {
        $reason = $e->reason instanceof BackedEnum ? (string) $e->reason->value : 'invalid';

        return 'invalid:'.$reason;
    }
}

function pythonLuVatVerdict(string $vat, string $pyPath): string
{
    if (preg_match('/\A[A-Z0-9 .\/\-]{1,25}\z/', strtoupper($vat)) !== 1) {
        return 'skip';
    }

    $script = "from stdnum.lu import tva\nprint('VALID' if tva.is_valid('".strtoupper($vat)."') else 'invalid')";
    $command = 'PYTHONPATH='.escapeshellarg($pyPath).' python3 -c '.escapeshellarg($script).' 2>/dev/null';

    $out = shell_exec($command);
    if (! is_string($out)) {
        return 'error';
    }

    $out = trim($out);

    return $out === '' ? 'error' : $out;
}
