<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EU\Eori;

it('accepts the broader official UK EORI width guidance without claiming issuance', function (string $prefix, int $width): void {
    // HMRC BOD4 Details says the EORI reference has12to15numbers. The current
    // GB checker describes12or15, a narrower service hint. The national envelope
    // accepts the broader bound; this synthetic row proves neither issuance nor
    // that this identifier would be accepted by the live checking service.
    $raw = $prefix.str_repeat('0', $width);
    expect(Eori::check($raw))->toBeNull()->and(Eori::parse($raw)->compact())->toBe($raw);
})->with([
    'GB thirteen digit body' => ['GB', 13],
    'GB fourteen digit body' => ['GB', 14],
    'XI thirteen digit body' => ['XI', 13],
    'XI fourteen digit body' => ['XI', 14],
]);
