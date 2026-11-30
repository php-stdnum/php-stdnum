<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Contract\Validator;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\CnpFormat;

it('implements the Stdnum capability contracts', function (): void {
    $cnp = Cnp::fake(seed: 42, now: new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC')));

    expect($cnp)->toBeInstanceOf(Validator::class)
        ->and($cnp)->toBeInstanceOf(Formattable::class)
        ->and($cnp)->toBeInstanceOf(Fakeable::class)
        ->and($cnp)->toBeInstanceOf(SemanticExtractor::class);
});

it('compact() and the default format() are the identity of the fixed-width value', function (): void {
    $cnp = Cnp::fake(seed: 7, now: new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC')));

    expect($cnp->compact())->toBe($cnp->value)
        ->and($cnp->format())->toBe($cnp->value)
        ->and($cnp->format(CnpFormat::Raw))->toBe($cnp->value);
});
