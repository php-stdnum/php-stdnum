<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EU;

use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\EU\Internal\NaceValue;
use Stdnum\Iso;
use Stdnum\Kind;
use Stringable;

/** Statistical classification of economic activities, Rev. 2. See eu.nace_rev2_1. */
#[NumberType(iso: Iso::EU, kind: Kind::EconomicActivity, name: 'Statistical classification of economic activities (NACE Rev. 2)', abbreviation: 'NACE Rev. 2', id: 'eu.nace_rev2')]
final readonly class NaceRev2 implements Detectable, Fakeable, Formattable, JsonSerializable, SemanticExtractor, Stringable
{
    use NaceValue;

    private const EXCEPTION = InvalidNaceRev2Exception::class;
}
