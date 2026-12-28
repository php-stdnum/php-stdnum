<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Attribute;

use Attribute;
use Stdnum\Iso;
use Stdnum\Kind;

/**
 * Declares, once per number type, what a class identifies: the single source of
 * truth for its ISO country, its {@see Kind} facet(s), and display metadata.
 *
 * A type usually has one kind. Some carry several: a personal ID that is also
 * the individual tax number is both {@see Kind::Person} and {@see Kind::Tax}
 * (docs/development/architecture.md#privacy-and-disclosure). Such a type declares its primary facet as `$kind` and the rest via
 * `$additionalKinds`; the registry indexes it under every facet its
 * {@see kinds()} lists, while `$kind` remains the single primary used for
 * display and detection.
 *
 * Consumed at build time by {@see \Stdnum\Registry\ManifestGenerator} and never
 * reflected on the hot path. The registry lists only the types of this package, so
 * the attribute does not register a class of your own.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class NumberType
{
    /** @var list<Kind> Facets beyond the primary $kind, in declaration order. */
    public readonly array $additionalKinds;

    /**
     * @param Kind        $kind            The primary facet (also the display/detection kind).
     * @param list<Kind>  $additionalKinds Further facets, e.g. [Kind::Tax] for a personal ID that is also the tax number.
     * @param  ?string  $id Stable external ID; preserve explicitly when renaming an exposed type.
     */
    public function __construct(
        public readonly Iso $iso,
        public readonly Kind $kind,
        public readonly string $name,
        public readonly ?string $localName = null,
        public readonly ?string $abbreviation = null,
        array $additionalKinds = [],
        public readonly ?string $id = null,
    ) {
        $this->additionalKinds = $additionalKinds;
    }

    /**
     * Every kind facet this type participates in: the primary `$kind` first,
     * then each additional facet, de-duplicated with declaration order kept.
     * A single-kind type returns a one-element list.
     *
     * @return non-empty-list<Kind>
     */
    public function kinds(): array
    {
        $kinds = [$this->kind];
        foreach ($this->additionalKinds as $kind) {
            if (! in_array($kind, $kinds, true)) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }
}
