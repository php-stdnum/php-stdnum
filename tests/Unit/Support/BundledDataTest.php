<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\MissingResourceException;
use Stdnum\Support\BundledData;

/*
 * A data file the library ships under resources/ that is missing or unusable is an
 * installation defect (Portability and shared primitives): it is reported as a MissingResourceException naming
 * the file — never as PHP's raw `require` \Error, and never as an empty table that
 * would answer "invalid" or "nothing matches" for every input.
 */

it('returns the table a bundled data file defines', function (): void {
    $table = BundledData::table(dirname(__DIR__, 3).'/resources/it/belfiore.php');

    expect($table['F205'] ?? null)->toBe('MILANO');
});

it('reports a missing data file by name', function (): void {
    $path = sys_get_temp_dir().'/stdnum-absent-'.bin2hex(random_bytes(6)).'.php';

    expect(static fn () => BundledData::table($path))
        ->toThrow(MissingResourceException::class, $path);

    try {
        BundledData::table($path);
    } catch (MissingResourceException $e) {
        expect($e->path)->toBe($path);
    }
});

it('names the missing data file when its path contains a readable directory', function (): void {
    $path = sys_get_temp_dir().'/stdnum-directory-'.bin2hex(random_bytes(6)).'.php';
    mkdir($path);

    try {
        expect(static fn () => BundledData::table($path))
            ->toThrow(MissingResourceException::class, $path);
    } finally {
        rmdir($path);
    }
});

it('reports a data file that does not define a table', function (): void {
    $path = sys_get_temp_dir().'/stdnum-damaged-'.bin2hex(random_bytes(6)).'.php';
    file_put_contents($path, "<?php\n\nreturn 'not a table';\n");

    try {
        expect(static fn () => BundledData::table($path))
            ->toThrow(MissingResourceException::class, $path);
    } finally {
        unlink($path);
    }
});

it('reports a data file it cannot read', function (): void {
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        $this->markTestSkipped('root can read any file');
    }
    $path = sys_get_temp_dir().'/stdnum-unreadable-'.bin2hex(random_bytes(6)).'.php';
    file_put_contents($path, "<?php\n\nreturn [];\n");
    chmod($path, 0o000);

    try {
        expect(static fn () => BundledData::table($path))
            ->toThrow(MissingResourceException::class, $path);
    } finally {
        chmod($path, 0o600);
        unlink($path);
    }
});

/**
 * Runs $calls in a copy of src/ that has no resources/ beside it — an installation
 * that pruned the data directory — and returns what each call returned or threw.
 *
 * @return array<string, array<string, mixed>>
 */
function runWithoutResources(): array
{
    $root = sys_get_temp_dir().'/stdnum-no-resources-'.bin2hex(random_bytes(6));
    $source = dirname(__DIR__, 3).'/src';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $target = $root.'/src/'.substr($file->getPathname(), strlen($source) + 1);
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0777, true);
        }
        copy($file->getPathname(), $target);
    }

    file_put_contents($root.'/probe.php', <<<'PHP'
        <?php
        spl_autoload_register(static function (string $class): void {
            if (str_starts_with($class, 'Stdnum\\')) {
                $file = __DIR__.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
                if (is_file($file)) {
                    require $file;
                }
            }
        });
        $calls = [
            'codice fiscale' => static fn () => Stdnum\IT\CodiceFiscale\CodiceFiscale::tryParse('XQZKWY91D08F205J'),
            'registry' => static fn () => Stdnum\Registry\Registry::all(),
        ];
        $out = [];
        foreach ($calls as $name => $call) {
            try {
                $result = $call();
                $out[$name] = ['returned' => is_object($result) ? $result::class : $result];
            } catch (Throwable $e) {
                $out[$name] = [
                    'threw' => $e::class,
                    'path' => $e instanceof Stdnum\MissingResourceException ? $e->path : null,
                    'message' => $e->getMessage(),
                ];
            }
        }
        echo json_encode($out);
        PHP);

    $proc = proc_open(
        [PHP_BINARY, '-d', 'display_errors=stderr', $root.'/probe.php'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    $stdout = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);

    $tree = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($tree as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);

    /** @var array<string, array<string, mixed>> */
    return json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
}

it('names the missing file when an installation has no resources directory', function (): void {
    $results = runWithoutResources();

    expect($results['codice fiscale']['threw'] ?? null)->toBe(MissingResourceException::class)
        ->and($results['codice fiscale']['path'])->toEndWith('/resources/it/belfiore.php')
        ->and($results['codice fiscale']['message'])->toContain('/resources/it/belfiore.php')
        ->and($results['registry']['threw'] ?? null)->toBe(MissingResourceException::class)
        ->and($results['registry']['path'])->toEndWith('/resources/registry/manifest.generated.php');
});
