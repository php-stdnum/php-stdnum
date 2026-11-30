<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Verification\ExistenceResult;
use Stdnum\Verification\ExistenceStatus;
use Stdnum\Verification\TraderInfo;
use Stdnum\Verification\UndeterminedReason;

it('models exists() as a first-class outcome, optionally carrying trader info', function (): void {
    $bare = ExistenceResult::exists();

    expect($bare->isExists())->toBeTrue()
        ->and($bare->isNotExists())->toBeFalse()
        ->and($bare->isUndetermined())->toBeFalse()
        ->and($bare->status)->toBe(ExistenceStatus::Exists)
        ->and($bare->reason)->toBeNull()
        ->and($bare->trader)->toBeNull();

    $withTrader = ExistenceResult::exists(new TraderInfo('ACME S.r.l.', 'Via Roma 1, Milano'));

    expect($withTrader->trader?->name)->toBe('ACME S.r.l.')
        ->and($withTrader->trader?->address)->toBe('Via Roma 1, Milano');
});

it('models notExists() as a first-class outcome with no reason', function (): void {
    $r = ExistenceResult::notExists();

    expect($r->isNotExists())->toBeTrue()
        ->and($r->isExists())->toBeFalse()
        ->and($r->isUndetermined())->toBeFalse()
        ->and($r->status)->toBe(ExistenceStatus::NotExists)
        ->and($r->reason)->toBeNull();
});

it('models undetermined() carrying every sub-reason, never collapsing to notExists', function (UndeterminedReason $reason): void {
    $r = ExistenceResult::undetermined($reason);

    expect($r->isUndetermined())->toBeTrue()
        ->and($r->isNotExists())->toBeFalse()     // the crucial distinction
        ->and($r->isExists())->toBeFalse()
        ->and($r->status)->toBe(ExistenceStatus::Undetermined)
        ->and($r->reason)->toBe($reason);
})->with([
    'timeout' => [UndeterminedReason::Timeout],
    'rate limited' => [UndeterminedReason::RateLimited],
    'service unavailable' => [UndeterminedReason::ServiceUnavailable],
    'transport error' => [UndeterminedReason::TransportError],
    'malformed response' => [UndeterminedReason::MalformedResponse],
]);

it('makes exactly one of the three arms true', function (ExistenceResult $r): void {
    $flags = [$r->isExists(), $r->isNotExists(), $r->isUndetermined()];

    expect(count(array_filter($flags)))->toBe(1);
})->with([
    'exists' => [ExistenceResult::exists()],
    'not exists' => [ExistenceResult::notExists()],
    'undetermined' => [ExistenceResult::undetermined(UndeterminedReason::Timeout)],
]);
