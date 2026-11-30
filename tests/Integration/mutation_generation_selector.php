<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration;

use RuntimeException;

/** Select an authenticated complement from the already-generated native parallel suite. */
final class MutationGenerationSelector
{
    private static ?array $configuration = null;

    private static ?int $freshTimeout = null;

    private static ?int $effectiveTimeout = null;

    /** The native Mutation and MutationTest keep their upstream IDs, including identical renderings. */
    private static ?\WeakMap $occurrenceIds = null;

    public static function observationKey(object $test): string
    {
        return self::$occurrenceIds[$test] ?? $test->getId();
    }

    /** Verify each enrolled repeated AST position against the entire original generation before selection. */
    private static function occurrences(array $tests, array $binding, array $authority, string $renderRoot): array
    {
        if (self::$occurrenceIds !== null || ($authority['schema'] ?? null) !== 'stdnum-pest-occurrences-v1'
            || $authority['lane'] !== $binding['lane'] || $authority['source_sha256'] !== $binding['source_sha256']
            || $authority['population'] !== count($tests) || ! is_array($authority['aliases'])) {
            throw new RuntimeException('Unbound native occurrence authority.');
        }
        $map = new \WeakMap();
        $order = hash_init('sha256');
        hash_update($order, '[');
        $seen = $keys = $reports = $ranks = $originals = [];
        foreach ($tests as $index => $test) {
            $m = $test->mutation;
            $id = $m->id;
            $path = $m->file->getRealPath();
            $render = realpath($m->modifiedSourcePath);
            if ($path === false || ! str_starts_with($path, $binding['physical_source'].'/src/')
                || is_link($path) || $render === false || is_link($m->modifiedSourcePath) || dirname($render) !== $renderRoot
                || ! preg_match('/\A[0-9a-f]{16}\z/D', $id) || $test->getId() !== $id || isset($keys[$id])) {
                throw new RuntimeException('Invalid native source/ID at occurrence readback.');
            }
            $renderHash = hash_file('sha256', $render);
            $diff = hash('sha256', $m->diff);
            $tuple = [$id, $m->mutator, $m->startLine, $m->endLine, $renderHash, $diff];
            hash_update($order, ($index === 0 ? '' : ',').json_encode($tuple, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            $rank = $ranks[$id] ?? 0;
            $ranks[$id] = $rank + 1;
            $seen[$id] = true;
            if (! isset($authority['aliases'][$id])) {
                if ($rank !== 0) {
                    throw new RuntimeException('Unenrolled duplicate native occurrence.');
                }
                continue;
            }
            $a = $authority['aliases'][$id];
            $position = $a['positions'][$rank] ?? null;
            $offset = $position[1] ?? null;
            $token = $a['token'];
            if ($rank === 0) {
                $originals[$path] ??= file_get_contents($path);
            }
            $original = $originals[$path];
            if ($path !== $binding['physical_source'].'/'.$a['path'] || $a['mutator'] !== $m->mutator
                || $a['start'] !== $m->startLine || $a['end'] !== $m->endLine || $a['render_sha256'] !== $renderHash
                || $a['diff_sha256'] !== $diff || $original === false || $a['original_sha256'] !== hash('sha256', $original)
                || count($a['positions']) < 2 || ! is_array($position) || count($position) !== 2
                || $position[0] !== $index + 1 || ! is_int($offset) || $offset < 0
                || ($rank && $offset <= $a['positions'][$rank - 1][1]) || ! is_string($token) || $token === ''
                || substr($original, $offset, strlen($token)) !== $token
                || 1 + substr_count(substr($original, 0, $offset), "\n") !== $a['start'] || isset($map[$test])) {
                throw new RuntimeException('Missing or changed native source occurrence.');
            }
            $key = substr(hash('sha256', "stdnum-pest-occurrence-v1\0".$id."\0".$a['original_sha256']."\0".$offset), 0, 16);
            if (isset($seen[$key]) || isset($keys[$key]) || isset($authority['aliases'][$key])) {
                throw new RuntimeException('Native occurrence identity collision.');
            }
            $keys[$key] = true;
            $map[$test] = $key;
            $reports[$key] = [$id, $index + 1, $offset];
        }
        foreach ($authority['aliases'] as $id => $a) {
            if (count($a['positions']) !== ($ranks[$id] ?? null)) {
                throw new RuntimeException('Incomplete native occurrence census.');
            }
        }
        hash_update($order, ']');
        if (! hash_equals($authority['order_sha256'], hash_final($order))) {
            throw new RuntimeException('Original native generation order changed.');
        }
        ksort($reports, SORT_STRING);
        self::$occurrenceIds = $map;
        return $reports;
    }

    /** Byte spans supplied by Pest's actual generator at the creation of each native Mutation object. */
    private static ?\WeakMap $sourceSpans = null;

    public static function recordSourceSpan(object $mutation, \PhpParser\Node $original): void
    {
        self::$sourceSpans ??= new \WeakMap();
        if (isset(self::$sourceSpans[$mutation]) || $original->getStartFilePos() < 0 ||
            $original->getEndFilePos() < $original->getStartFilePos()) {
            throw new RuntimeException('Missing or repeated native mutation AST source span.');
        }
        self::$sourceSpans[$mutation] = [$original->getStartFilePos(), $original->getEndFilePos()];
    }

    /** Construct the descriptor before dispatch, using the actual nodes. Equal render bytes alone cannot locate a mutation. */
    private static function generatedAuthority(array $tests, array $binding, array $capture): array
    {
        $counts = [];
        foreach ($tests as $test) {
            $id = $test->getId();
            $counts[$id] = 1 + ($counts[$id] ?? 0);
        }
        $order = hash_init('sha256');
        hash_update($order, '[');
        $aliases = $original = [];
        foreach ($tests as $i => $test) {
            $m = $test->mutation;
            if (!isset(self::$sourceSpans[$m])) {
                throw new RuntimeException('Native occurrence has no originating parser observation.');
            }
            $path = $m->file->getRealPath();
            $render = hash_file('sha256', $m->modifiedSourcePath);
            $diff = hash('sha256', $m->diff);
            $tuple = [$m->id, $m->mutator, $m->startLine, $m->endLine, $render, $diff];
            hash_update($order, ($i === 0 ? '' : ',').json_encode($tuple, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            if ($counts[$m->id] === 1) {
                continue;
            }
            if ($path === false || !str_starts_with($path, $binding['physical_source'].'/src/')) {
                throw new RuntimeException('Foreign native occurrence source.');
            }
            $original[$path] ??= file_get_contents($path);
            [$start, $end] = self::$sourceSpans[$m];
            $token = substr($original[$path], $start, $end - $start + 1);
            $base = ['path' => substr($path, strlen($binding['physical_source']) + 1), 'mutator' => $m->mutator,
                'original_sha256' => hash('sha256', $original[$path]), 'render_sha256' => $render,
                'diff_sha256' => $diff, 'start' => $m->startLine, 'end' => $m->endLine, 'token' => $token];
            $alias = $aliases[$m->id] ?? ($base + ['positions' => []]);
            if ($base !== array_diff_key($alias, ['positions' => true])) {
                throw new RuntimeException('Ambiguous native occurrence at unlike source nodes.');
            }
            $alias['positions'][] = [$i + 1, $start];
            $aliases[$m->id] = $alias;
        }
        hash_update($order, ']');
        $descriptor = ['schema' => 'stdnum-pest-occurrences-v1', 'lane' => $binding['lane'],
            'source_sha256' => $binding['source_sha256'], 'population' => count($tests),
            'basis_sha256' => $capture['private_generator_sha256'], 'order_sha256' => hash_final($order),
            'aliases' => (object) $aliases];
        $bytes = json_encode($descriptor, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $out = fopen($capture['path'], 'xb');
        if ($out === false || fwrite($out, $bytes) !== strlen($bytes) || !fflush($out) || !fsync($out) ||
            !fclose($out) || hash_file('sha256', $capture['path']) !== hash('sha256', $bytes)) {
            throw new RuntimeException('Native occurrence descriptor was not published intact.');
        }
        return [json_decode($bytes, true, flags: JSON_THROW_ON_ERROR), hash('sha256', $bytes)];
    }

    public static function configure(string $file, string $sha256): void
    {
        if (self::$configuration !== null || realpath($file) !== $file || ! is_file($file) || is_link($file)
            || ! hash_equals($sha256, (string) hash_file('sha256', $file))) {
            throw new RuntimeException('Unverified native generation configuration.');
        }
        $bytes = file_get_contents($file);
        if ($bytes === false || ! hash_equals($sha256, hash('sha256', $bytes))) {
            throw new RuntimeException('Native generation configuration changed during readback.');
        }
        self::$configuration = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
    }

    /** Independently identify a set of native OR terms, without modifying their actual invocation order. */
    public static function filterIdentity(array $filters): array
    {
        $values = array_values($filters);
        sort($values, SORT_STRING);
        $ctx = hash_init('sha256');
        $previous = null;
        foreach ($values as $term) {
            if (! is_string($term) || $term === $previous) {
                throw new RuntimeException('Invalid or duplicate native filter.');
            }
            hash_update($ctx, pack('N', strlen($term)).$term);
            $previous = $term;
        }

        return [count($values), hash_final($ctx)];
    }

    /** Called on the native flattened list before any worker is started. */
    public static function select(array $tests, array $coverage, float $baselineSeconds): array
    {
        $config = self::$configuration;
        if (! is_array($config) || $tests === [] || ! is_finite($baselineSeconds) || $baselineSeconds <= 0 || self::$freshTimeout !== null) {
            throw new RuntimeException('Native generation requires one complete non-empty generated population.');
        }
        $binding = $config['binding'];
        $source = $binding['physical_source'];
        $fresh = $tests[0]->observedNativeTimeout();
        if ($fresh !== (int) ($baselineSeconds + max(5, $baselineSeconds * 0.2)) || $fresh <= 0) {
            throw new RuntimeException('Native initial worker timeout differs from its measured policy.');
        }
        $timeout = $fresh;
        if (! is_int($timeout) || $timeout <= 0) {
            throw new RuntimeException('Invalid effective native timeout.');
        }
        $binding['worker_timeout_seconds'] = $timeout;
        $population = $filters = $skip = $pending = $originals = [];
        $authority = $config['occurrence_authority'] ?? null;
        $capture = $config['occurrence_capture'] ?? null;
        $authorityHash = $config['occurrence_authority_sha256'] ?? null;
        if ($capture !== null) {
            if ($authority !== null || $binding['lane'] !== '2') {
                throw new RuntimeException('Ambiguous native occurrence authority.');
            }
            [$authority, $authorityHash] = self::generatedAuthority($tests, $binding, $capture);
        }
        $occurrences = $authority === null ? [] : self::occurrences($tests, $binding, $authority, $config['render_root']);
        $lastFile = null;
        $byRange = [];
        foreach ($tests as $test) {
            $m = $test->mutation;
            $id = $authority === null ? $m->id : self::observationKey($test);
            $path = $m->file->getRealPath();
            if (isset($config['render_spool'])) {
                MutationRenderSpool::acquire($m, false);
            }
            $render = realpath($m->modifiedSourcePath);
            if (preg_match('/\A[0-9a-f]{16}\z/D', $id) !== 1 || isset($population[$id])
                || $path === false || ! str_starts_with($path, $source.'/src/') || is_link($path)
                || $render === false || is_link($m->modifiedSourcePath) || dirname($render) !== $config['render_root']
                || $m->startLine <= 0 || $m->endLine < $m->startLine || $m->diff === '') {
                throw new RuntimeException('Invalid or duplicate native generation coordinate.');
            }
            $originals[$path] ??= hash_file('sha256', $path);
            $bytes = file_get_contents($render);
            if ($bytes === false || $originals[$path] === false || basename($render) !== hash('xxh3', $bytes)
                || $m->id !== hash('xxh3', $path.$m->mutator.$bytes)) {
                throw new RuntimeException('Native mutation ID or rendered-file identity changed.');
            }
            $modified = hash('sha256', $bytes);
            if (isset($config['render_spool'])) {
                MutationRenderSpool::release($m, false);
                $spoolRows[$id] = hash_file('sha256', dirname($render, 2).'/rows/'.$id);
            }
            if ($originals[$path] === $modified) {
                throw new RuntimeException('Native mutation did not change source bytes.');
            }
            $population[$id] = [$id, substr($path, strlen($source) + 1), $m->mutator, $originals[$path], $modified, $m->startLine, $m->endLine];
            if ($path !== $lastFile) {
                $byRange = [];
                $lastFile = $path;
            }
            $range = $m->startLine.':'.$m->endLine;
            $filters[$id] = $byRange[$range] ??= self::filterIdentity($test->observedNativeFilters($coverage));
            $pending[] = $test;
        }
        ksort($population, SORT_STRING);
        ksort($filters, SORT_STRING);
        $rows = array_values($population);
        $receipt = ['schema' => 'stdnum-native-generation-selection-v1', 'mode' => $config['mode'],
            'binding' => $binding, 'population' => $rows,
            'filters' => (object) $filters, 'skipped' => (object) $skip, 'initial_suite_seconds' => $baselineSeconds,
            'fresh_worker_timeout_seconds' => $fresh, 'worker_timeout_seconds' => $timeout,
            'native_skipped_kill_credit' => 0];
        if (isset($config['render_spool'])) {
            $receipt['spool_rows_sha256'] = (object) $spoolRows;
        }
        if ($authority !== null) {
            $receipt['occurrence_authority'] = $authority;
            $receipt['occurrence_authority']['aliases'] = (object) $authority['aliases'];
            $receipt['occurrence_authority_sha256'] = $authorityHash;
            $receipt['occurrences'] = (object) $occurrences;
        }
        $body = json_encode($receipt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
        $file = $config['receipt'];
        $partial = $file.'.partial';
        $out = fopen($partial, 'xb');
        if ($out === false) {
            throw new RuntimeException('Cannot open exclusive native generation receipt.');
        }
        try {
            if (fwrite($out, $body) !== strlen($body) || ! fflush($out) || ! fsync($out)) {
                throw new RuntimeException('Incomplete native generation receipt.');
            }
        } finally {
            fclose($out);
        }
        if (hash_file('sha256', $partial) !== hash('sha256', $body) || ! link($partial, $file) || ! unlink($partial)) {
            throw new RuntimeException('Native generation receipt could not be verified and published.');
        }
        self::$freshTimeout = $fresh;
        self::$effectiveTimeout = $timeout;

        return $pending;
    }

    public static function workerTimeout(int $fresh): int
    {
        if (self::$freshTimeout !== $fresh || self::$effectiveTimeout === null) {
            throw new RuntimeException('Native worker started before verified population closure or with changed timeout.');
        }

        return self::$effectiveTimeout;
    }
}
