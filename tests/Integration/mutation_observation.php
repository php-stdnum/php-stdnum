<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration;

use Closure;
use Pest\Mutate\MutationSuite;
use Pest\Mutate\MutationTest;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Observe the qualified private Pest copy; never reinterpret a timeout as a kill. */
final class MutationObservation
{
    private static array $records = [];

    private static function key(MutationTest $test): string
    {
        return method_exists($test, 'observationKey') ? $test->observationKey() : $test->getId();
    }

    private static function directory(): string
    {
        $root = getenv('STDNUM_MUTATION_OBSERVATIONS');
        if ($root === false || ! is_dir($root) || is_link($root)) {
            throw new RuntimeException('Mutation observation directory is unavailable.');
        }

        return $root;
    }

    private static function write(string $id): void
    {
        $body = json_encode(self::$records[$id], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
        if (file_put_contents(self::directory().'/'.$id.'/record.json', $body) !== strlen($body)) {
            throw new RuntimeException('Cannot retain complete mutation process observation.');
        }
    }

    public static function register(MutationTest $test): void
    {
        $mutation = $test->mutation;
        $id = self::key($test);
        if (preg_match('/\A[0-9a-f]{16}\z/D', $id) !== 1 || isset(self::$records[$id])) {
            throw new RuntimeException('Invalid or duplicate mutation observation identity.');
        }
        $directory = self::directory().'/'.$id;
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot own a unique mutation observation.');
        }
        $original = file_get_contents($mutation->file->getRealPath());
        $modified = file_get_contents($mutation->modifiedSourcePath);
        if ($original === false || $modified === false || strlen($original) > 4194304 || strlen($modified) > 4194304) {
            throw new RuntimeException('Mutation source is unreadable or above its observation budget.');
        }
        foreach (['original' => $original, 'modified' => $modified] as $kind => $source) {
            $path = self::directory().'/sources/'.hash('sha256', $source).'.php';
            if (! file_exists($path) && file_put_contents($path, $source) !== strlen($source)) {
                throw new RuntimeException('Cannot retain actual mutation source.');
            }
            if (file_get_contents($path) !== $source) {
                throw new RuntimeException('Mutation source readback differs.');
            }
        }
        self::$records[$id] = [
            'id' => $id,
            'state' => 'registered',
            'file' => $mutation->file->getRealPath(),
            'mutator' => $mutation->mutator,
            'start_line' => $mutation->startLine,
            'end_line' => $mutation->endLine,
            'diff' => $mutation->diff,
            'diff_nonempty' => $mutation->diff !== '',
            'original_sha256' => hash('sha256', $original),
            'modified_sha256' => hash('sha256', $modified),
            'modified_source_path' => $mutation->modifiedSourcePath,
            'applied_readback' => $original !== $modified && file_get_contents($mutation->modifiedSourcePath) === $modified,
            'stdout_bytes' => 0,
            'stderr_bytes' => 0,
        ];
        if ($id !== $mutation->id) {
            self::$records[$id]['native_id'] = $mutation->id;
        }
        self::write($id);
    }

    public static function uncovered(MutationTest $test): void
    {
        $id = self::key($test);
        self::$records[$id]['state'] = 'finished';
        self::$records[$id]['result'] = $test->result()->value;
        self::write($id);
    }

    public static function callback(MutationTest $test, Process $process, array $filters): Closure
    {
        $id = self::key($test);
        $record = &self::$records[$id];
        $record['state'] = 'started';
        $record['command'] = $process->getCommandLine();
        $record['argv'] = (new ReflectionProperty($process, 'commandline'))->getValue($process);
        $record['selected_filters'] = array_values($filters);
        $record['result_cache_disabled_required'] = getenv('STDNUM_MUTATION_DISABLE_RESULT_CACHE') === '1';
        $record['compact_printer_required'] = getenv('STDNUM_MUTATION_CHILD_COMPACT') === '1';
        $record['timeout'] = $process->getTimeout();
        $record['mutation_environment'] = array_intersect_key($process->getEnv(), array_flip(['PEST_MUTATION_TESTING', 'PEST_MUTATION_FILE', 'PARATEST', 'TEST_TOKEN', 'UNIQUE_TEST_TOKEN', 'LARAVEL_PARALLEL_TESTING', 'STDNUM_MUTATION_CHILD_ID']));
        self::write($id);
        $bounded = MutationOutputCapture::callback($process);

        return static function (string $type, string $chunk) use ($bounded, $id): void {
            // The existing qualified cap always drains the process and rejects
            // the whole run before any over-budget output could become credit.
            $bounded($type, $chunk);
            $name = $type === Process::OUT ? 'stdout' : 'stderr';
            $path = self::directory().'/'.$id.'/'.$name.'.log';
            if (file_put_contents($path, $chunk, FILE_APPEND) !== strlen($chunk)) {
                throw new RuntimeException('Cannot retain mutation output completely.');
            }
            self::$records[$id][$name.'_bytes'] += strlen($chunk);
        };
    }

    public static function finished(MutationTest $test, Process $process): void
    {
        $id = self::key($test);
        $record = &self::$records[$id];
        $record['state'] = 'finished';
        $record['result'] = $test->result()->value;
        $record['exit_code'] = $process->getExitCode();
        $record['signaled'] = $process->hasBeenSignaled();
        $record['term_signal'] = $record['signaled'] ? $process->getTermSignal() : null;
        $record['duration'] = $test->duration();
        $record['capture'] = MutationOutputCapture::statistics($process);
        self::write($id);
    }

    public static function suiteFinished(): void
    {
        if (! class_exists(MutationSuite::class, false)) {
            return;
        }
        $inventory = [];
        foreach (MutationSuite::instance()->repository->all() as $collection) {
            foreach ($collection->tests() as $test) {
                $id = self::key($test);
                if (isset($inventory[$id])) {
                    throw new RuntimeException('Duplicate native occurrence in complete suite inventory.');
                }
                $inventory[$id] = ['result' => $test->result()->value, 'file' => $test->mutation->file->getRealPath(), 'mutator' => $test->mutation->mutator];
            }
        }
        $body = json_encode(['inventory' => $inventory, 'registered' => array_keys(self::$records)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
        if (file_put_contents(self::directory().'/inventory.json', $body) !== strlen($body)) {
            throw new RuntimeException('Cannot retain complete generated mutant inventory.');
        }
    }
}
