<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EU\Eori;
use Stdnum\EU\EoriFormat;
use Stdnum\Integration\IdentifierPresenter;

it('fully redacts an EORI whose graphic national body already consists of masking characters', function (): void {
    foreach (['DE*', 'RO**', 'FR'.str_repeat('*', 15)] as $raw) {
        $number = Eori::parse($raw);
        expect($number->format(EoriFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->not->toBe($raw)
            ->and((new IdentifierPresenter())->present($number, 'masked'))->toBe(str_repeat('*', strlen($raw)));
    }
});
