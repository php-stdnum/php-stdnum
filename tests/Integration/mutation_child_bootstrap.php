<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Record the interpreter and actual override inside each worker, before Pest boots.
require_once __DIR__.'/mutation_child_invocation.php';

use NunoMaduro\Collision\Adapters\Phpunit\Printers\DefaultPrinter;
use NunoMaduro\Collision\Adapters\Phpunit\Support\ResultReflection;
use PHPUnit\Event\Application\Finished;
use PHPUnit\Event\Application\FinishedSubscriber;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Runner\TestSuiteSorter;
use PHPUnit\TestRunner\TestResult\Facade as ResultFacade;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;

(static function (): void {
    if (($_SERVER['argv'] ?? null) !== ($GLOBALS['argv'] ?? null) || ! is_array($_SERVER['argv'] ?? null)) {
        throw new RuntimeException('Mutation child argument globals differ.');
    }
    $directory = getenv('STDNUM_MUTATION_CHILD_PROOFS');
    $id = getenv('STDNUM_MUTATION_CHILD_ID');
    $target = getenv('PEST_MUTATION_TESTING');
    $modified = getenv('PEST_MUTATION_FILE');
    if ($directory === false || ! is_dir($directory) || is_link($directory)
        || $id === false || preg_match('/\A[0-9a-f]{16}\z/D', $id) !== 1
        || $target === false || $modified === false || ! is_file($target) || ! is_file($modified)) {
        throw new RuntimeException('Mutation child source/runtime identity is unavailable.');
    }
    $extensions = [];
    foreach (get_loaded_extensions() as $extension) {
        $extensions[$extension] = phpversion($extension);
    }
    ksort($extensions);
    $ini = [];
    foreach ([php_ini_loaded_file(), php_ini_scanned_files()] as $files) {
        foreach (explode(',', (string) $files) as $file) {
            $file = trim($file);
            if ($file !== '') {
                $ini[$file] = hash_file('sha256', $file);
            }
        }
    }
    $record = [
        'id' => $id,
        'php_binary' => realpath(PHP_BINARY),
        'php_binary_sha256' => hash_file('sha256', PHP_BINARY),
        'php_version' => PHP_VERSION,
        'php_int_size' => PHP_INT_SIZE,
        'extensions' => $extensions,
        'ini_files_sha256' => $ini,
        'target' => realpath($target),
        'override' => realpath($modified),
        'target_sha256_at_entry' => hash_file('sha256', $target),
        'override_sha256_at_entry' => hash_file('sha256', $modified),
        'diagnostics' => ['count' => 0, 'first' => []],
        'diagnostic_presentation' => ['display_errors' => ini_get('display_errors'), 'log_errors' => ini_get('log_errors')],
        'filter_transport' => null,
        'child_autoload' => null,
        'test_result' => null,
        'finished' => false,
    ];
    $stream = fopen($directory.'/'.$id.'.json', 'xb');
    if ($stream === false) {
        throw new RuntimeException('Mutation child identity must own a unique proof.');
    }
    $write = static function (array $value) use ($stream): void {
        $body = json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
        rewind($stream);
        if (fwrite($stream, $body) !== strlen($body) || ! ftruncate($stream, strlen($body)) || ! fflush($stream)) {
            throw new RuntimeException('Mutation child identity output is incomplete.');
        }
    };
    $write($record);
    // Preserve PHP's default warning semantics (return false), while avoiding
    // unbounded repeated presentation before PHPUnit installs its own handler.
    // PHPUnit's subsequent diagnostics remain visible in its ordinary output.
    set_error_handler(static function (int $type, string $message, string $file, int $line) use (&$record, $write): bool {
        $record['diagnostics']['count']++;
        if (count($record['diagnostics']['first']) < 16) {
            $record['diagnostics']['first'][] = ['type' => $type, 'file' => $file, 'line' => $line];
        }
        if ($record['diagnostics']['count'] === 1) {
            $write($record);
        }

        return false;
    });
    $observe = getenv('STDNUM_MUTATION_OBSERVATIONS') !== false;
    $prioritize = getenv('STDNUM_MUTATION_PRIORITY_CLASSES') !== false;
    $transported = array_filter($_SERVER['argv'], static fn (string $arg): bool => str_starts_with($arg, '--filter="STDNUM_MUTATION_FILTER_'));
    if ($observe || $prioritize || $transported !== []) {
        $autoload = getenv('STDNUM_MUTATION_CHILD_AUTOLOAD');
        $autoloadHash = getenv('STDNUM_MUTATION_CHILD_AUTOLOAD_SHA256');
        if ($autoload === false || $autoloadHash === false || ! is_file($autoload) || is_link($autoload)
            || hash_file('sha256', $autoload) !== $autoloadHash) {
            throw new RuntimeException('The mutation child source autoloader is unqualified.');
        }
        // Match Pest's printer prelude before its Composer files run.
        $_SERVER['COLLISION_PRINTER'] = 'DefaultPrinter';
        require $autoload;
        $record['child_autoload'] = ['path' => realpath($autoload), 'sha256' => $autoloadHash];
    }
    if ($prioritize) {
        require_once __DIR__.'/mutation_priority.php';
        \Stdnum\Tests\Integration\MutationPriority::install(static function (array $order) use (&$record, $write): void {
            $runner = (new ReflectionClass(PHPUnit\TextUI\TestRunner::class))->getFileName();
            $order['runner_sha256'] = hash_file('sha256', $runner);
            $order['helper_sha256'] = hash_file('sha256', __DIR__.'/mutation_priority.php');
            $record['priority_order'] = $order;
            $write($record);
        });
    }
    $record['filter_transport'] = \Stdnum\Tests\Integration\MutationChildInvocation::installFilterPredicate($_SERVER['argv']);
    $subscriber = null;
    if ($observe) {
        // Only the real Application Finished event witnesses a complete PHPUnit run.
        // Retain aggregate counts; messages, stack traces and data-set values are unnecessary.
        $subscriber = new class () implements FinishedSubscriber {
            public int $finishes = 0;

            public ?array $result = null;

            public ?array $resultCache = null;

            public function notify(Finished $event): void
            {
                $this->finishes++;
                $configuration = ConfigurationRegistry::get();
                $this->resultCache = [
                    'enabled' => $configuration->cacheResult(),
                    'order_uses_cache' => $configuration->executionOrder() === TestSuiteSorter::ORDER_DURATION
                        || $configuration->executionOrderDefects() === TestSuiteSorter::ORDER_DEFECTS_FIRST,
                ];
                $result = ResultFacade::result();
                $assertionFailures = 0;
                foreach ($result->testFailedEvents() as $failure) {
                    $type = $failure->throwable()->className();
                    if (is_a($type, AssertionFailedError::class, true)) {
                        $assertionFailures++;
                    }
                }
                $this->result = [
                    'tests' => ResultReflection::numberOfTests($result),
                    'run' => $result->numberOfTestsRun(),
                    'assertions' => $result->numberOfAssertions(),
                    'failures' => $result->numberOfTestFailedEvents(),
                    'assertion_failures' => $assertionFailures,
                    'errors' => $result->numberOfErrors(),
                    'issues' => $result->hasIssues() || $result->hasSkippedTests()
                        || $result->hasTestSuiteSkippedEvents() || $result->hasIssuesIgnoredByBaseline(),
                    'phpunit_exit' => $event->shellExitCode(),
                ];
            }
        };
        EventFacade::instance()->registerSubscriber($subscriber);
    }
    register_shutdown_function(static function () use (&$record, $target, $modified, $write, $stream, $subscriber): void {
        $record['finished'] = true;
        $record['test_result'] = $subscriber?->finishes === 1 ? $subscriber->result : null;
        $record['result_cache'] = $subscriber?->finishes === 1 ? $subscriber->resultCache : null;
        $record['printer'] = class_exists(DefaultPrinter::class, false) ? [
            'class' => DefaultPrinter::class,
            'sha256' => hash_file('sha256', (new ReflectionClass(DefaultPrinter::class))->getFileName()),
            'compact' => DefaultPrinter::compact(),
        ] : null;
        $record['target_included'] = in_array(realpath($target), array_map(realpath(...), get_included_files()), true);
        $record['effective_source_sha256_at_exit'] = hash_file('sha256', $target);
        $record['wrapper_target'] = null;
        $record['wrapper_override'] = null;
        if (class_exists(Pest\Mutate\Support\StreamWrapper::class, false)) {
            foreach (['path' => 'wrapper_target', 'override' => 'wrapper_override'] as $property => $key) {
                $reflection = new ReflectionProperty(Pest\Mutate\Support\StreamWrapper::class, $property);
                if ($reflection->isInitialized()) {
                    $record[$key] = realpath($reflection->getValue());
                }
            }
        }
        $error = error_get_last();
        $record['last_error'] = $error === null ? null : array_intersect_key($error, array_flip(['type', 'file', 'line']));
        $record['filter_predicate'] = \Stdnum\Tests\Integration\MutationChildInvocation::filterStatistics();
        $record['filter_matcher'] = null;
        if (class_exists('PHPUnit\\Runner\\Filter\\NameFilterIterator', false)) {
            $matcher = (new ReflectionClass('PHPUnit\\Runner\\Filter\\NameFilterIterator'))->getFileName();
            $record['filter_matcher'] = ['path' => realpath($matcher), 'sha256' => hash_file('sha256', $matcher)];
        }
        $record['filter_bootstrapper'] = null;
        if (class_exists('Pest\\Bootstrappers\\BootOverrides', false)) {
            $boot = (new ReflectionClass('Pest\\Bootstrappers\\BootOverrides'))->getFileName();
            $record['filter_bootstrapper'] = ['path' => realpath($boot), 'sha256' => hash_file('sha256', $boot)];
        }
        $write($record);
        fclose($stream);
    });
})();
