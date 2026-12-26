<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Registry;

use InvalidArgumentException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Scheme;
use Stdnum\Support\BundledData;

/**
 * Read-only index of every registered number type, keyed by ISO country and by
 * the {@see Kind} facet.
 *
 * Backed by a generated manifest ({@see ManifestGenerator}); the static API
 * performs no runtime reflection.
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
 */
final class Registry
{
    private const MANIFEST_PATH = __DIR__.'/../../resources/registry/manifest.generated.php';

    /**
     * @var list<ManifestEntry>|null
     */
    private static ?array $entries = null;

    /**
     * Entries already found, by canonical ID, by class and by country. Adapters select a type
     * for every value they convert, and walking the manifest again costs more than most conversions.
     *
     * @var array{id?: array<string, ManifestEntry>, class?: array<string, ManifestEntry>, iso?: array<string, list<ManifestEntry>>}|null
     */
    private static ?array $found = null;

    /**
     * Every registered number type.
     *
     * @return list<ManifestEntry>
     */
    public static function all(): array
    {
        return self::$entries ??= self::load();
    }

    /**
     * Select one registered type by canonical ID (case-insensitive), or by its
     * exact registered FQCN, optionally prefixed by one namespace separator.
     * Membership is checked without invoking an autoloader.
     *
     * @return ManifestEntry
     * @throws InvalidArgumentException for an unknown or malformed selector.
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public static function resolve(string $selector): array
    {
        if ($selector === '' || strlen($selector) > 256 || preg_match('/\\A[\\x20-\\x7E]+\\z/D', $selector) !== 1) {
            throw new InvalidArgumentException('Unknown or malformed registered identifier selector.');
        }

        $class = str_starts_with($selector, '\\') ? substr($selector, 1) : $selector;
        $id = strtolower($selector);
        $isId = preg_match('/\\A(?:[a-z]{2}|global)\\.[a-z][a-z0-9]*(?:_[a-z0-9]+)*\\z/D', $id) === 1;

        return ($isId ? self::find('id', $id) : self::find('class', $class))
            ?? throw new InvalidArgumentException('Unknown or malformed registered identifier selector.');
    }

    /**
     * The stable external ID of an exact registered FQCN.
     *
     * @throws InvalidArgumentException when the class is not registered.
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public static function idFor(string $registeredClass): string
    {
        $entry = strlen($registeredClass) <= 256 ? self::find('class', $registeredClass) : null;

        return $entry['id'] ?? throw new InvalidArgumentException('The identifier class is not registered.');
    }

    /**
     * Number types issued by a given country.
     *
     * @return list<ManifestEntry>
     */
    public static function byIso(#[\SensitiveParameter] Iso $iso): array
    {
        if (isset(self::$found['iso'][$iso->value])) {
            return self::$found['iso'][$iso->value];
        }
        $matches = [];
        foreach (self::all() as $entry) {
            if ($entry['iso'] === $iso->value) {
                $matches[] = $entry;
            }
        }

        return self::$found['iso'][$iso->value] = $matches;
    }

    /**
     * Number types of a given kind facet (e.g. every VAT number). A multi-facet
     * type — a personal ID that is also the tax number (docs/development/architecture.md#privacy-and-disclosure) — is returned
     * for each of its kinds.
     *
     * @return list<ManifestEntry>
     */
    public static function byKind(Kind $kind): array
    {
        $matches = [];
        foreach (self::all() as $entry) {
            if (in_array($kind->value, self::kindsOf($entry), true)) {
                $matches[] = $entry;
            }
        }

        return $matches;
    }

    /** @return list<ManifestEntry> International schemes, independent of country selectors. */
    public static function byScheme(Scheme $scheme): array
    {
        $matches = [];
        foreach (self::all() as $entry) {
            if (($entry['scheme'] ?? null) === $scheme->value) {
                $matches[] = $entry;
            }
        }

        return $matches;
    }

    /**
     * The kind facets an entry participates in: its full `kinds` list when it
     * declares several (a personal ID that is also the tax number — Privacy and disclosure),
     * else its lone primary `kind`. This is what {@see byKind()} indexes on.
     *
     * @param  ManifestEntry  $entry
     * @return non-empty-list<string>
     */
    public static function kindsOf(#[\SensitiveParameter] array $entry): array
    {
        return $entry['kinds'] ?? [$entry['kind']];
    }

    /**
     * Number types issued by any country in a supranational grouping (e.g. every
     * EU number). The facet `Scope::region()` resolves through here.
     *
     * @return list<ManifestEntry>
     */
    public static function byRegion(Region $region): array
    {
        $matches = [];
        foreach (self::all() as $entry) {
            if ($entry['iso'] !== null && $region->includes(Iso::from($entry['iso']))) {
                $matches[] = $entry;
            }
        }

        return $matches;
    }

    /**
     * Drop the in-memory cache, for the tests of this library. The registry does not
     * change while a process runs. After an update, restart the workers instead.
     *
     * @internal
     */
    public static function flush(): void
    {
        self::$entries = null;
        self::$found = null;
    }

    /**
     * @param 'class'|'id' $field
     *
     * @return ManifestEntry|null
     */
    private static function find(string $field, string $value): ?array
    {
        if (isset(self::$found[$field][$value])) {
            return self::$found[$field][$value];
        }
        foreach (self::all() as $entry) {
            if ($entry[$field] === $value) {
                return self::$found[$field][$value] = $entry;
            }
        }

        return null;
    }

    /**
     * A missing or unreadable manifest, or one that does not return an array, is a
     * {@see \Stdnum\MissingResourceException}, never an empty registry that would make
     * detect() match nothing (docs/development/architecture.md#portability-and-shared-primitives).
     *
     * @return list<ManifestEntry>
     */
    private static function load(): array
    {
        /** @var list<ManifestEntry> */
        return BundledData::table(self::MANIFEST_PATH);
    }
}
