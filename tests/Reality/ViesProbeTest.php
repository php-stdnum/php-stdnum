<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Reality\ViesProbe;

it('classifies live VIES evidence by its response', function (?string $body, string $expected): void {
    expect(ViesProbe::verdict($body)->value)->toBe($expected);
})->with([
    'no body received' => [null, 'indeterminate'],
    'confirmed' => ['{"isValid":true,"userError":"VALID"}', 'valid'],
    'positive without tag' => ['{"isValid":true}', 'valid'],
    'lapsed' => ['{"isValid":false,"userError":"INVALID"}', 'unassigned'],
    'member unavailable' => ['{"isValid":false,"userError":"MS_UNAVAILABLE"}', 'indeterminate'],
    'service error without verdict' => ['{"userError":"MS_UNAVAILABLE"}', 'indeterminate'],
    'service error wrapper' => ['{"actionSucceed":false,"errorWrappers":[{"error":"MS_UNAVAILABLE"}]}', 'indeterminate'],
    'unreadable' => ['<html></html>', 'invalid_response'],
    'missing verdict' => ['{}', 'invalid_response'],
    'invalid verdict' => ['{"isValid":"false","userError":"INVALID"}', 'invalid_response'],
    'conflicting verdict' => ['{"isValid":true,"userError":"INVALID"}', 'invalid_response'],
    'unknown response' => ['{"isValid":false,"userError":"NEW_RESPONSE"}', 'invalid_response'],
]);
