<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Registry;

use ReflectionClass;
use RuntimeException;
use Stdnum\Attribute\GlobalNumberType;
use Stdnum\Attribute\NumberType;
use Stdnum\Kind;

/**
 * Build-time scanner that turns `#[NumberType]` class attributes into the
 * generated registry manifest, so {@see Registry} never reflects at runtime.
 * Invoked via `composer generate-manifest`.
 *
 * @phpstan-type ManifestEntry array{
 *     class: class-string,
 *     id: string,
 *     iso: string|null,
 *     scheme?: string,
 *     kind: string,
 *     kinds?: non-empty-list<string>,
 *     name: string,
 *     localName: string|null,
 *     abbreviation: string|null
 * }
 *
 * @internal
 */
final class ManifestGenerator
{
    /**
     * Discover every `#[NumberType]` class under $srcDir (the PSR-4 root of the
     * `Stdnum\` namespace) and return manifest entries in a stable order.
     *
     * @return list<ManifestEntry>
     */
    public function generate(string $srcDir): array
    {
        $entries = [];
        $ids = [];
        $classes = [];

        foreach ($this->phpFiles($srcDir) as $file) {
            $class = $this->classFor($srcDir, $file);
            if ($class === null || ! $this->declaresType($file, $class) || ! $this->isLoadable($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            $attributes = $reflection->getAttributes(NumberType::class);
            $globalAttributes = $reflection->getAttributes(GlobalNumberType::class);
            if ($attributes !== [] && $globalAttributes !== []) {
                throw new \InvalidArgumentException('An identifier cannot declare both a jurisdiction and a global scheme.');
            }
            if ($attributes === [] && $globalAttributes === []) {
                continue;
            }

            $entry = $attributes !== []
                ? $this->entryFor($class, $attributes[0]->newInstance())
                : $this->globalEntryFor($class, $globalAttributes[0]->newInstance());
            $classKey = strtolower($class);
            if (isset($ids[$entry['id']]) || isset($classes[$classKey])) {
                throw new \InvalidArgumentException('Registered identifier IDs and classes must be unique.');
            }
            $ids[$entry['id']] = true;
            $classes[$classKey] = true;
            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * Map a discovered `#[NumberType]` to its manifest entry. A single-kind type
     * gets **no** `kinds` key — its entry is byte-for-byte what it was before
     * multi-kind support (docs/development/architecture.md#privacy-and-disclosure) — while a multi-facet type carries the full
     * `kinds` list right after the primary `kind`.
     *
     * @param  class-string  $class
     * @return ManifestEntry
     */
    public function entryFor(string $class, NumberType $meta): array
    {
        $kinds = $meta->kinds();

        $entry = [
            'class' => $class,
            'iso' => $meta->iso->value,
            'kind' => $meta->kind->value,
        ];

        if (count($kinds) > 1) {
            $entry['kinds'] = array_map(static fn (Kind $kind): string => $kind->value, $kinds);
        }

        $entry['name'] = $meta->name;
        $entry['localName'] = $meta->localName;
        $entry['abbreviation'] = $meta->abbreviation;
        $basename = substr($class, (int) strrpos($class, '\\') + 1);
        $name = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $basename));
        $id = $meta->id ?? strtolower($meta->iso->value).'.'.$name;
        if (strlen($id) > 256 || preg_match('/\\A'.strtolower($meta->iso->value).'\\.[a-z][a-z0-9]*(?:_[a-z0-9]+)*\\z/D', $id) !== 1) {
            throw new \InvalidArgumentException('The identifier ID must use its lowercase ISO prefix and a snake_case name.');
        }
        $entry['id'] = $id;

        return $entry;
    }

    /**
     * Separate global grammar: the national metadata and its ID rule are unchanged.
     *
     * @param class-string $class
     * @return ManifestEntry
     */
    public function globalEntryFor(string $class, GlobalNumberType $meta): array
    {
        $basename = substr($class, (int) strrpos($class, '\\') + 1);
        $name = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $basename));
        $id = $meta->id ?? $meta->scheme->value.'.'.$name;
        if (strlen($id) > 256 || preg_match('/\Aglobal\.[a-z][a-z0-9]*(?:_[a-z0-9]+)*\z/D', $id) !== 1) {
            throw new \InvalidArgumentException('A global identifier ID must use the global prefix and a snake_case name.');
        }

        return [
            'class' => $class,
            'iso' => null,
            'scheme' => $meta->scheme->value,
            'kind' => $meta->kind->value,
            'name' => $meta->name,
            'localName' => $meta->localName,
            'abbreviation' => $meta->abbreviation,
            'id' => $id,
        ];
    }

    /**
     * Write the manifest as a plain-array PHP file. Returns the entry count.
     */
    public function write(string $srcDir, string $manifestPath): int
    {
        $entries = $this->generate($srcDir);

        $directory = dirname($manifestPath);
        if (! is_dir($directory) && ! mkdir($directory, 0o775, true) && ! is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create manifest directory "%s".', $directory));
        }

        // Without their position, the entries after a new type stay as they were.
        $list = preg_replace('/^  \d+ => \n/m', '', var_export($entries, true));
        $php = "<?php\n\ndeclare(strict_types=1);\n\n"
            ."// AUTO-GENERATED by `composer generate-manifest` — do not edit by hand.\n\n"
            .'return '.$list.";\n";

        if (file_put_contents($manifestPath, $php) === false) {
            throw new RuntimeException(sprintf('Unable to write manifest "%s".', $manifestPath));
        }

        return count($entries);
    }

    /**
     * Recursively collect every `.php` file under $srcDir, sorted for stable
     * output.
     *
     * @return list<string>
     */
    private function phpFiles(string $srcDir): array
    {
        if (! is_dir($srcDir)) {
            return [];
        }

        $entries = scandir($srcDir);
        if ($entries === false) {
            return [];
        }

        $files = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $srcDir.'/'.$entry;
            if (is_dir($path)) {
                foreach ($this->phpFiles($path) as $nested) {
                    $files[] = $nested;
                }
            } elseif (str_ends_with($entry, '.php')) {
                $files[] = $path;
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Map an absolute file path under the PSR-4 root to its fully-qualified
     * class name.
     *
     * @return class-string|null
     */
    private function classFor(string $srcDir, string $file): ?string
    {
        $relative = ltrim(substr($file, strlen($srcDir)), '/\\');
        if (! str_ends_with($relative, '.php')) {
            return null;
        }

        /** @var class-string $class */
        $class = 'Stdnum\\'.str_replace('/', '\\', substr($relative, 0, -4));

        return $class;
    }

    /**
     * Whether the class can be autoloaded in this environment. Framework
     * adapters (e.g. a Laravel `ServiceProvider`) extend base classes that ship
     * only as `suggest`/dev dependencies; when those are absent, autoloading
     * the adapter throws. Such a class can never carry a `#[NumberType]`, so
     * treat the failure as "not a number type" rather than letting it abort the
     * whole scan.
     */
    private function isLoadable(string $class): bool
    {
        try {
            return class_exists($class);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether the file actually declares a type named after its class basename.
     * Guards against autoloading procedural files (e.g. a `Functions.php`
     * registered via composer `autoload.files`), which would redeclare on load.
     */
    private function declaresType(string $file, string $class): bool
    {
        $contents = file_get_contents($file);
        if ($contents === false) {
            return false;
        }

        $shortName = substr($class, (int) strrpos($class, '\\') + 1);

        // The name may live in an import alias or later in a grouped attribute.
        // This is only a candidate filter; reflection above establishes identity.
        return preg_match('/\\b(?:GlobalNumberType|NumberType)\\b/i', $contents) === 1
            && preg_match('/\\b(?:class|enum|interface|trait)\\s+'.preg_quote($shortName, '/').'\\b/', $contents) === 1;
    }
}
