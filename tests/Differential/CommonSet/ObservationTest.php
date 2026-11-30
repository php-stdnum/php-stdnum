<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Differential\Arm;
use Stdnum\Tests\Differential\CommonSet\Projection;
use Stdnum\Tests\Differential\Runner;

/** Apply a real source fault in one physical arm, and always read back/restore it. */
function withObservationFault(string $relative, string $from, string $to, string $class, string $input, string $mode, string $probe, Closure $assert): void
{
    $root = dirname(__DIR__, 3);
    $copy = sys_get_temp_dir().'/stdnum-observation-'.bin2hex(random_bytes(6));
    mkdir($copy);
    foreach (['src', 'resources'] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        mkdir($copy.'/'.$directory);
        foreach ($iterator as $file) {
            $target = $copy.'/'.substr($file->getPathname(), strlen($root) + 1);
            if ($file->isDir()) {
                mkdir($target);
            } else {
                copy($file->getPathname(), $target);
            }
        }
    }
    $population = $copy.'/common.json';
    file_put_contents($population, json_encode([$class], JSON_THROW_ON_ERROR));
    $environment = getenv('STDNUM_COMMON_CLASSES');
    putenv('STDNUM_COMMON_CLASSES='.$population);
    $path = $copy.'/'.$relative;
    $original = (string) file_get_contents($path);
    expect(substr_count($original, $from))->toBe(1);
    $changed = str_replace($from, $to, $original);
    file_put_contents($path, $changed);
    expect(file_get_contents($path))->toBe($changed)->not->toBe($original);
    try {
        $runner = new Runner(new Arm($root, 'original'), new Arm($copy, 'physical-fault'), [$input], __DIR__.'/'.$probe, [$class]);
        $assert($runner->compare($mode));
    } finally {
        file_put_contents($path, $original);
        expect(file_get_contents($path))->toBe($original);
        $runner = new Runner(new Arm($root, 'original'), new Arm($copy, 'physical-restored'), [$input], __DIR__.'/'.$probe, [$class]);
        $expected = $mode === 'detection' ? 34 : 1;
        expect($runner->compare($mode))->toBe([0, $expected, []]);
        putenv($environment === false ? 'STDNUM_COMMON_CLASSES' : 'STDNUM_COMMON_CLASSES='.$environment);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($copy, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($copy);
    }
}

it('measures typed check reason identity even when the backed value is unchanged', function (string $probe): void {
    withObservationFault(
        'src/RO/Cnp/Cnp.php',
        'return $e->reason;',
        'return $e->reason === \\Stdnum\\RO\\Cnp\\Enum\\InvalidCnpReason::InvalidFormat ? \\Stdnum\\GenericInvalidReason::InvalidFormat : $e->reason;',
        Stdnum\RO\Cnp\Cnp::class,
        '#',
        'verdict',
        $probe,
        function (array $result): void {
            expect($result[1])->toBe(1)->and($result[0])->toBe(1);
        }
    );
})->with(['probe.php', 'exception-probe.php']);

it('measures candidate evidence names independently of their unchanged confidence count', function (): void {
    withObservationFault(
        'src/DE/Vat.php',
        'return [Corroboration::Checksum];',
        'return [Corroboration::CrossField];',
        Stdnum\DE\Vat::class,
        '135792460',
        'detection',
        'probe.php',
        function (array $result): void {
            expect($result[1])->toBe(34)->and($result[0])->toBeGreaterThan(0);
        }
    );
});

it('observes registry-dependent old API changes while selecting only the original rows', function (string $probe): void {
    withObservationFault(
        'src/EU/Vat.php',
        'public static function check(#[\\SensitiveParameter] string $value, ?DateTimeImmutable $now = null): ?InvalidReason'."\n    {",
        'public static function check(#[\\SensitiveParameter] string $value, ?DateTimeImmutable $now = null): ?InvalidReason'."\n    {\n        if (in_array(\\Stdnum\\NO\\Vat::class, array_column(Registry::all(), 'class'), true)) { return \\Stdnum\\GenericInvalidReason::InvalidChecksum; }",
        Stdnum\EU\Vat::class,
        '#',
        'verdict',
        $probe,
        function (array $result): void {
            expect($result[1])->toBe(1)->and($result[0])->toBe(1);
        }
    );
})->with(['probe.php', 'exception-probe.php']);

it('rejects a detection ID outside both actual source populations', function (): void {
    expect(method_exists(Projection::class, 'addedCandidates'))->toBeTrue();
    expect(fn () => Projection::addedCandidates([], ['Unregistered\\New:1:person:checksum'], ['Old'], ['New']))->toThrow(RuntimeException::class);
});

it('compares original candidate detail and counts only known additive candidates', function (): void {
    expect(method_exists(Projection::class, 'addedCandidates'))->toBeTrue();
    expect(Projection::addedCandidates(['Old:1:person:checksum'], ['New:0:tax:', 'Old:1:person:checksum'], ['Old'], ['New']))->toBe(1);
    expect(fn () => Projection::addedCandidates(['Old:1:person:checksum'], ['Old:1:person:cross_field'], ['Old'], ['New']))->toThrow(RuntimeException::class);
});

it('compares every retained exception byte even when a bounded Unicode label is not UTF-8', function (): void {
    $root = dirname(__DIR__, 3);
    $copy = sys_get_temp_dir().'/stdnum-exception-bytes-'.bin2hex(random_bytes(6));
    mkdir($copy);
    foreach (['src', 'resources'] as $directory) {
        mkdir($copy.'/'.$directory);
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $file) {
            $target = $copy.'/'.substr($file->getPathname(), strlen($root) + 1);
            $file->isDir() ? mkdir($target) : copy($file->getPathname(), $target);
        }
    }
    $input = '10.1/éÉiİıß'.str_repeat('a', 128);
    $inputs = [$input, $input.'b'];
    $population = $copy.'/common.json';
    file_put_contents($population, json_encode([Stdnum\AT\Vat::class], JSON_THROW_ON_ERROR));
    $environment = getenv('STDNUM_COMMON_CLASSES');
    putenv('STDNUM_COMMON_CLASSES='.$population);
    $path = $copy.'/src/Support/Redact.php';
    $original = (string) file_get_contents($path);
    $from = 'private const KEEP = 8;';
    expect(substr_count($original, $from))->toBe(1)
        ->and(preg_match('//u', Stdnum\Support\Redact::label($input)))->toBeFalse();
    $damaged = str_replace($from, 'private const KEEP = 7;', $original);
    $observe = static function () use ($root, $copy, $inputs): array {
        try {
            return (new Runner(new Arm($root, 'original-bytes'), new Arm($copy, 'physical-bytes'), $inputs, __DIR__.'/exception-probe.php', [Stdnum\AT\Vat::class]))->compare('verdict');
        } catch (RuntimeException $error) {
            return ['transport_failure', $error->getMessage()];
        }
    };
    try {
        $healthy = $observe();
        file_put_contents($path, $damaged);
        expect(file_get_contents($path))->toBe($damaged)->not->toBe($original);
        $applied = $observe();
        file_put_contents($path, $original);
        expect(file_get_contents($path))->toBe($original);
        $restored = $observe();
    } finally {
        file_put_contents($path, $original);
        putenv($environment === false ? 'STDNUM_COMMON_CLASSES' : 'STDNUM_COMMON_CLASSES='.$environment);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($copy, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($copy);
    }
    expect($healthy)->toBe([0, 2, []])
        ->and($applied[0])->toBe(2)->and($applied[1])->toBe(2)
        ->and($restored)->toBe([0, 2, []]);
});
