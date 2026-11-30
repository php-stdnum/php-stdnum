<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IT\CodiceFiscale\Internal\Omocodia;

it('exposes the seven substitutable numeric positions', function (): void {
    expect(Omocodia::NUMERIC_POSITIONS)->toBe([6, 7, 9, 10, 12, 13, 14]);
});

it('decodes a substituted letter back to its digit', function (string $char, string $digit): void {
    expect(Omocodia::decodeDigit($char))->toBe($digit);
})->with([
    'L->0' => ['L', '0'],
    'M->1' => ['M', '1'],
    'N->2' => ['N', '2'],
    'P->3' => ['P', '3'],
    'Q->4' => ['Q', '4'],
    'R->5' => ['R', '5'],
    'S->6' => ['S', '6'],
    'T->7' => ['T', '7'],
    'U->8' => ['U', '8'],
    'V->9' => ['V', '9'],
]);

it('leaves an ordinary digit unchanged', function (): void {
    foreach (['0', '3', '5', '9'] as $d) {
        expect(Omocodia::decodeDigit($d))->toBe($d);
    }
});

it('canonicalizes a non-substituted code to itself', function (): void {
    expect(Omocodia::canonicalize('XQZKWY91D08F205J'))->toBe('XQZKWY91D08F205J');
});

it('reverses substitutions at the numeric positions, leaving letters elsewhere', function (): void {
    // A Belfiore digit (pos 13) substituted L->0.
    expect(Omocodia::canonicalize('XQZKWY91D08F2L5U'))->toBe('XQZKWY91D08F205U');
});

it('reverses a substitution in the year and day fields', function (): void {
    // year pos 7: 1->M ; day pos 9: 0->L  =>  canonical restores 91 and 08.
    expect(Omocodia::canonicalize('XQZKWY9MDL8F205J'))->toBe('XQZKWY91D08F205J');
});
