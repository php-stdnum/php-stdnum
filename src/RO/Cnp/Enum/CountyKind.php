<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Enum;

enum CountyKind: string
{
    case County = 'county';
    case BucharestMunicipality = 'bucharest_municipality';
    case BucharestSector = 'bucharest_sector';
    case DefunctSector = 'defunct_sector';
    case Unified = 'unified';

    /**
     * A district code the issuing jurisdiction lists as assignable but whose
     * meaning it does not publish — codes `80..83` (see
     * {@see \Stdnum\RO\Cnp\Internal\Counties}). Valid, but resolving to no county,
     * sector or documented purpose.
     */
    case Unresolved = 'unresolved';
}
