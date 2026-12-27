<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Attribute;

use Attribute;
use Stdnum\Kind;
use Stdnum\Scheme;

/**
 * Build-time metadata for an international scheme; never a country (docs/development/architecture.md#registry-and-detection).
 * Like {@see NumberType}, it does not register a class of your own.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class GlobalNumberType
{
    public function __construct(
        public Kind $kind,
        public string $name,
        public ?string $localName = null,
        public ?string $abbreviation = null,
        public ?string $id = null,
        public Scheme $scheme = Scheme::Global,
    ) {
    }
}
