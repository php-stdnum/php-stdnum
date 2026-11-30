<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration;

use ErrorException;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\PcovDriver;
use SebastianBergmann\CodeCoverage\Driver\XdebugDriver;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\StaticAnalysis\CachingFileAnalyser;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ParsingFileAnalyser;
use SebastianBergmann\CodeUnitReverseLookup\Wizard;
use UnexpectedValueException;

/** Read the pinned parallel worker format without compiling a large PHP source literal. */
final class MutationCoverageReport
{
    private const HEADER = "<?php\nreturn \\unserialize(<<<'END_OF_COVERAGE_SERIALIZATION'\n";

    private const FOOTER = "\nEND_OF_COVERAGE_SERIALIZATION\n);";

    /** @var array<string, int> Exact assignment counts from the stopped ParaTest worker instances. */
    private static array $assignments = [];

    public static function workerStopped(string $path, int $assignments): void
    {
        self::$assignments[$path] = $assignments;
    }

    public static function idleWithoutReport(string $path): bool
    {
        return (self::$assignments[$path] ?? null) === 0 && ! file_exists($path) && ! is_link($path);
    }

    public static function read(string $path): CodeCoverage
    {
        if (realpath(dirname($path)) !== realpath(sys_get_temp_dir()) || is_link($path) || ! is_file($path)) {
            throw new UnexpectedValueException('Expected a regular worker coverage report in the managed temporary directory.');
        }
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw new UnexpectedValueException('Cannot open worker coverage.');
        }
        try {
            $stat = fstat($file);
            $limit = (int) getenv('STDNUM_VERIFY_MAX_WORK_BYTES');
            $memory = ini_parse_quantity(ini_get('memory_limit'));
            $length = $stat['size'] - strlen(self::HEADER) - strlen(self::FOOTER);
            if (($stat['mode'] & 0170000) !== 0100000 || $length <= 0
                || ($limit <= 0 && $memory <= 0)
                || ($limit > 0 && $stat['size'] > $limit)
                || ($memory > 0 && $length > $memory - memory_get_usage(true))
                || fread($file, strlen(self::HEADER)) !== self::HEADER) {
                throw new UnexpectedValueException('Unexpected or oversized worker coverage frame.');
            }
            $payload = fread($file, $length);
            if ($payload === false || strlen($payload) !== $length
                || fread($file, strlen(self::FOOTER)) !== self::FOOTER || fread($file, 1) !== '') {
                throw new UnexpectedValueException('Incomplete worker coverage frame.');
            }
        } finally {
            fclose($file);
        }

        set_error_handler(static function (int $severity, string $message): never {
            throw new ErrorException($message, 0, $severity);
        });
        try {
            $coverage = unserialize($payload, ['allowed_classes' => [
                CodeCoverage::class, ProcessedCodeCoverageData::class, PcovDriver::class, XdebugDriver::class, Filter::class,
                Wizard::class, CachingFileAnalyser::class, ParsingFileAnalyser::class,
            ]]);
        } catch (\Throwable $error) {
            throw new UnexpectedValueException('Invalid serialized worker coverage.', previous: $error);
        } finally {
            restore_error_handler();
        }
        unset($payload);
        if (! $coverage instanceof CodeCoverage || ! ($coverage->driverIsPcov() || $coverage->driverIsXdebug())) {
            throw new UnexpectedValueException('Expected native worker coverage.');
        }
        // Xdebug may also report branch and path data. Preserve its scalar payload.
        $functions = $coverage->getData(true)->functionCoverage();
        array_walk_recursive($functions, static function (mixed $value): void {
            if ($value !== null && ! is_scalar($value)) {
                throw new UnexpectedValueException('Invalid worker function coverage.');
            }
        });
        foreach ($coverage->getTests() as $id => $test) {
            if (! is_string($id) || ! is_array($test) || count($test) !== 2
                || ! is_string($test['size'] ?? null) || ! is_string($test['status'] ?? null)) {
                throw new UnexpectedValueException('Invalid worker test metadata.');
            }
        }

        // Detach the map before touching its arrays to avoid an entire copy on write.
        // Equal strings share a PHP reference when the unchanged native writer serializes
        // the merged map. Original keys, order, empty and null lines are preserved.
        $data = $coverage->getData(true);
        $map = $data->lineCoverage();
        $data->setLineCoverage([]);
        $identities = [];
        foreach ($map as $filename => &$lines) {
            if (! is_string($filename) || ! is_array($lines)) {
                throw new UnexpectedValueException('Invalid worker file coverage.');
            }
            foreach ($lines as $line => &$tests) {
                if (! is_int($line)) {
                    throw new UnexpectedValueException('Invalid worker line number.');
                }
                if ($tests === null) {
                    continue;
                }
                if (! is_array($tests)) {
                    throw new UnexpectedValueException('Invalid worker line coverage.');
                }
                foreach ($tests as $index => $id) {
                    if (! is_string($id)) {
                        throw new UnexpectedValueException('Invalid covered test ID.');
                    }
                    $identities[$id] ??= $id;
                    $tests[$index] = &$identities[$id];
                }
            }
            unset($tests);
        }
        unset($lines);
        $data->setLineCoverage($map);

        return $coverage;
    }
}
