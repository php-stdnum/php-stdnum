<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\ES\Internal;

/**
 * @internal
 *
 * The Spanish mod-23 control letter — the check-letter mechanism shared by the
 * DNI/NIE personal identity number ({@see \Stdnum\ES\Dni}) and the same letter
 * as it appears inside the NIF-based VAT ({@see \Stdnum\ES\Vat}). Two genuine
 * callers, so the mechanism is extracted (Portability and shared primitives: share the mechanism, keep the
 * body-selection policy local — a DNI feeds its 8 digits, a NIE feeds the
 * X/Y/Z→0/1/2 substitution plus 7 digits).
 *
 * The letter is `TABLE[body mod 23]`; the table and the mod-23 rule are sourced
 * from the Ministerio del Interior / AEAT (es.dni, es.vat).
 */
final class DniControl
{
    /** The control table, indexed by the numeric body modulo 23. */
    private const TABLE = 'TRWAGMYFPDXBNJZSQVHLCKE';

    /**
     * The mod-23 control letter for a numeric body (the caller has already
     * applied any X/Y/Z→0/1/2 substitution).
     */
    public static function letter(#[\SensitiveParameter] string $digits): string
    {
        return self::TABLE[(int) $digits % 23];
    }
}
