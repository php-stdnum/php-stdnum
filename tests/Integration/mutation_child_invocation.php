<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration;

use RuntimeException;

/** Repair only parent CLI flags leaked by the qualified Pest mutation runner. */
final class MutationChildInvocation
{
    private const string FILTER_MARKER = 'STDNUM_MUTATION_FILTER_';

    private static array $filterCache = [];

    private static array $filterCalls = [];

    public static function arguments(string $php, array $arguments): array
    {
        if (! str_starts_with($php, '/') || ! is_executable($php)) {
            throw new RuntimeException('The native mutation parent PHP must be explicit.');
        }
        $bootstrap = getenv('STDNUM_MUTATION_CHILD_BOOTSTRAP');
        if ($bootstrap === false || ! is_file($bootstrap)) {
            throw new RuntimeException('The mutation child identity bootstrap is unavailable.');
        }
        $retained = [];
        for ($index = 0; $index < count($arguments); $index++) {
            $argument = $arguments[$index];
            if (in_array($argument, ['--processes', '--min'], true)) {
                if (! isset($arguments[$index + 1]) || str_starts_with($arguments[$index + 1], '--')) {
                    throw new RuntimeException('A leaked parent option has no value.');
                }
                $index++;

                continue;
            }
            if (str_starts_with($argument, '--processes=') || str_starts_with($argument, '--min=')) {
                continue;
            }
            if (str_contains($argument, 'auto_prepend_file')) {
                throw new RuntimeException('A competing mutation child bootstrap is unqualified.');
            }
            $retained[] = $argument;
        }

        return [$php, '-d', 'auto_prepend_file='.$bootstrap, '-d', 'display_errors=0', '-d', 'log_errors=0', ...$retained];
    }

    /** Keep native OR terms intact, using a private file for oversized arguments. */
    public static function nativeArguments(string $php, array $arguments, array $patterns): array
    {
        $command = self::arguments($php, $arguments);
        if (getenv('STDNUM_MUTATION_PRIORITY_CLASSES') !== false) {
            // Only the parent reads Pest's automatic report. Keep the serial child's full PCOV collection and writer.
            $autoload = getenv('STDNUM_MUTATION_CHILD_AUTOLOAD');
            $report = '--coverage-php='.dirname((string) $autoload).'/pestphp/pest/.temp/coverage.php';
            $index = array_search($report, $command, true);
            $device = lstat('/dev/null');
            if (! is_string($autoload) || $index === false || filetype('/dev/null') !== 'char' || $device['rdev'] !== 259) {
                throw new RuntimeException('The automatic native coverage destination or null device is unqualified.');
            }
            $command[$index] = '--coverage-php=/dev/null';
        }
        if (getenv('STDNUM_MUTATION_DISABLE_RESULT_CACHE') === '1') {
            // Pest enables caching for serial children. Pin precedence and verify PHPUnit's effective setting.
            $command = array_values(array_filter($command, static fn (string $argument): bool => ! in_array($argument, ['--cache-result', '--do-not-cache-result'], true)));
            $command[] = '--cache-result';
            $command[] = '--do-not-cache-result';
        }
        // Pest consumes the parent's --compact before passing arguments to its mutation plugin.
        if (getenv('STDNUM_MUTATION_CHILD_COMPACT') === '1' && ! in_array('--compact', $command, true)) {
            $command[] = '--compact';
        }
        foreach ($command as $index => $argument) {
            if (! str_starts_with($argument, '--filter=')) {
                continue;
            }
            if (strlen($argument) <= 98304 && self::compilable(substr($argument, 9))) {
                continue;
            }
            if ($argument !== '--filter="'.implode('|', $patterns).'"' || $patterns === []) {
                throw new RuntimeException('Only exact native mutation OR filters can use private transport.');
            }
            $body = json_encode(['kind' => 'native-pest-or-v1', 'argument' => $argument, 'patterns' => array_values($patterns)], JSON_THROW_ON_ERROR);
            if (strlen($body) > 8388608) {
                throw new RuntimeException('Native filter exceeds its private transport budget.');
            }
            $digest = hash('sha256', $body);
            $file = self::filterDirectory().'/'.$digest.'.json';
            if (! file_exists($file)) {
                $stream = fopen($file, 'xb');
                if ($stream === false || fwrite($stream, $body) !== strlen($body) || ! fclose($stream)) {
                    throw new RuntimeException('Cannot retain the complete native filter.');
                }
                chmod($file, 0o600);
            }
            if (is_link($file) || ! is_file($file) || file_get_contents($file) !== $body) {
                throw new RuntimeException('Native filter transport readback differs.');
            }
            $command[$index] = '--filter="'.self::FILTER_MARKER.$digest.'"';
        }

        return $command;
    }

    private static function compilable(string $expression): bool
    {
        // This is only the tool's selector compile probe; no subject code runs.
        set_error_handler(static fn (): bool => true);
        try {
            return preg_match($expression, '') !== false;
        } finally {
            restore_error_handler();
        }
    }

    private static function filterDirectory(): string
    {
        $directory = getenv('STDNUM_MUTATION_FILTER_DIR');
        if ($directory === false || ! is_dir($directory) || is_link($directory) || realpath($directory) !== $directory) {
            throw new RuntimeException('A private native-filter directory is required.');
        }

        return $directory;
    }

    private static function filter(string $digest): array
    {
        if (isset(self::$filterCache[$digest])) {
            return self::$filterCache[$digest];
        }
        if (preg_match('/\A[0-9a-f]{64}\z/D', $digest) !== 1) {
            throw new RuntimeException('Invalid native-filter marker.');
        }
        $file = self::filterDirectory().'/'.$digest.'.json';
        if (is_link($file) || ! is_file($file) || filesize($file) > 8388608 || hash_file('sha256', $file) !== $digest) {
            throw new RuntimeException('Native-filter payload identity differs.');
        }
        $body = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $patterns = $body['patterns'] ?? null;
        if (($body['kind'] ?? null) !== 'native-pest-or-v1' || ! is_array($patterns) || $patterns === []
            || ! array_is_list($patterns) || array_filter($patterns, is_string(...)) !== $patterns
            || ($body['argument'] ?? null) !== '--filter="'.implode('|', $patterns).'"') {
            throw new RuntimeException('Native-filter terms or original argument differ.');
        }
        $chunks = [];
        $current = '';
        foreach ($patterns as $pattern) {
            if (str_contains($pattern, '"') || @preg_match('"'.$pattern.'"', '') === false) {
                throw new RuntimeException('A native mutation term is not independently representable.');
            }
            if ($current !== '' && strlen($current) + strlen($pattern) + 1 > 4096) {
                $chunks[] = '"'.$current.'"';
                $current = '';
            }
            $current .= ($current === '' ? '' : '|').$pattern;
        }
        if ($current !== '') {
            $chunks[] = '"'.$current.'"';
        }
        foreach ($chunks as $chunk) {
            if (@preg_match($chunk, '') === false) {
                throw new RuntimeException('A bounded native mutation OR chunk is not representable.');
            }
        }
        self::$filterCalls[$digest] = ['calls' => 0, 'matched' => 0];

        return self::$filterCache[$digest] = ['file' => $file, 'argument' => $body['argument'], 'patterns' => $patterns, 'chunks' => $chunks];
    }

    /** Exactly the original preg_match path for ordinary short expressions. */
    public static function filterExpressionMatches(string $expression, string $name, ?array &$matches = null): int|false
    {
        if (preg_match('/\A"'.self::FILTER_MARKER.'([0-9a-f]{64})"\z/D', $expression, $marker) !== 1) {
            return @preg_match($expression, $name, $matches);
        }
        $filter = self::filter($marker[1]);
        self::$filterCalls[$marker[1]]['calls']++;
        foreach ($filter['chunks'] as $chunk) {
            $result = @preg_match($chunk, $name, $matches);
            if ($result === false) {
                throw new RuntimeException('A qualified native OR chunk failed during selection.');
            }
            if ($result === 1) {
                self::$filterCalls[$marker[1]]['matched']++;

                return 1;
            }
        }

        return 0;
    }

    /** Install the one-line private PHPUnit hook only for a transported filter. */
    public static function installFilterPredicate(array $arguments): ?array
    {
        $transport = null;
        foreach ($arguments as $index => $argument) {
            if (preg_match('/\A--filter="'.self::FILTER_MARKER.'([0-9a-f]{64})"\z/D', $argument, $marker) !== 1) {
                continue;
            }
            if ($transport !== null) {
                throw new RuntimeException('Multiple native-filter markers are unqualified.');
            }
            $filter = self::filter($marker[1]);
            $logical = $arguments;
            $logical[$index] = $filter['argument'];
            $transport = ['payload_sha256' => $marker[1], 'payload_file' => $filter['file'],
                'argument_index' => $index, 'argument_bytes' => strlen($filter['argument']),
                'argument_sha256' => hash('sha256', $filter['argument']),
                'term_sha256' => [],
                'wire_argv_sha256' => self::argvFingerprint($arguments),
                'logical_argv_sha256' => self::argvFingerprint($logical),
                'chunks' => array_map(static fn (string $chunk): array => ['bytes' => strlen($chunk), 'sha256' => hash('sha256', $chunk)], $filter['chunks'])];
            $transport['term_sha256'] = array_map(static fn (string $pattern): string => hash('sha256', $pattern), $filter['patterns']);
        }
        if ($transport === null) {
            return null;
        }
        $private = getenv('STDNUM_MUTATION_NAME_FILTER');
        $expected = getenv('STDNUM_MUTATION_NAME_FILTER_SHA256');
        $boot = getenv('STDNUM_MUTATION_BOOT_OVERRIDES');
        $bootHash = getenv('STDNUM_MUTATION_BOOT_OVERRIDES_SHA256');
        if ($private === false || $expected === false || ! is_file($private) || is_link($private)
            || hash_file('sha256', $private) !== $expected || class_exists('PHPUnit\\Runner\\Filter\\NameFilterIterator', false)
            || $boot === false || $bootHash === false || ! is_file($boot) || is_link($boot)
            || hash_file('sha256', $boot) !== $bootHash || class_exists('Pest\\Bootstrappers\\BootOverrides', false)) {
            throw new RuntimeException('The private PHPUnit filter hook is unqualified.');
        }
        spl_autoload_register(static function (string $class) use ($boot): void {
            if ($class === 'Pest\\Bootstrappers\\BootOverrides') {
                require $boot;
            }
        }, true, true);

        return $transport;
    }

    public static function filterStatistics(): array
    {
        return self::$filterCalls;
    }

    public static function argvFingerprint(array $arguments): string
    {
        $body = '';
        foreach ($arguments as $argument) {
            $body .= strlen($argument).':'.$argument;
        }

        return hash('sha256', $body);
    }
}
