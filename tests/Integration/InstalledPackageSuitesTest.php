<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// The application hosts run their suites against the installed package, which omits
// the development tools that .gitattributes excludes from the distribution. Such a
// reference fails only in the host job, so the ordinary suite rejects it up front.

/** @return list<string> */
function developmentOnlyClasses(string $root): array
{
    $classes = [];
    foreach (file($root.'/.gitattributes', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('#^/src/(\S+)\.php\s+export-ignore$#', $line, $match) === 1) {
            $classes[] = 'Stdnum\\'.str_replace('/', '\\', $match[1]);
        }
    }

    return $classes;
}

/** @return list<string> */
function installedPackageSuiteFiles(string $root): array
{
    $files = [];
    foreach (['doctrine', 'laravel', 'symfony'] as $host) {
        $directory = $root.'/tests/Integration/'.$host;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        // Shared suites that the host configuration or its runner adds from tests/Integration.
        preg_match_all('#(?:\.\./|tests/Integration/)([A-Za-z]+Test\.php)#', file_get_contents($directory.'/phpunit.xml').file_get_contents($directory.'/run.py'), $shared);
        foreach ($shared[1] as $name) {
            $files[] = $root.'/tests/Integration/'.$name;
        }
    }

    return array_values(array_unique($files));
}

/**
 * @param  list<string>  $classes
 * @return list<string>
 */
function developmentOnlyReferences(string $code, array $classes): array
{
    return array_values(array_filter($classes, static fn (string $class): bool => str_contains($code, $class)
        || str_contains($code, str_replace('\\', '\\\\', $class))));
}

it('keeps development-only classes out of the suites run against the installed package', function (): void {
    $root = dirname(__DIR__, 2);
    $classes = developmentOnlyClasses($root);
    expect($classes)->toContain('Stdnum\\Doctrine\\TypeGenerator', 'Stdnum\\Registry\\ManifestGenerator');
    $files = installedPackageSuiteFiles($root);
    expect($files)->toContain($root.'/tests/Integration/DoctrineConversionTest.php', $root.'/tests/Integration/doctrine/DbalSuite.php', $root.'/tests/Integration/SymfonyFormTest.php');
    foreach ($files as $file) {
        expect(developmentOnlyReferences((string) file_get_contents($file), $classes))->toBe([], $file);
    }
    // The source suite may use the tools; the scan recognises both spellings of a reference.
    expect(developmentOnlyReferences((string) file_get_contents(__DIR__.'/DoctrineGeneratorTest.php'), $classes))->toBe(['Stdnum\\Doctrine\\TypeGenerator'])
        ->and(developmentOnlyReferences("'Stdnum\\\\Registry\\\\ProvenanceDoc'", $classes))->toBe(['Stdnum\\Registry\\ProvenanceDoc']);
});
