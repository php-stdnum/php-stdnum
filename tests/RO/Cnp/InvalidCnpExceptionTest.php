<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Enum\InvalidCnpReason;
use Stdnum\RO\Cnp\Exception\InvalidCnpException;

it('exposes the value and reason on every factory', function (): void {
    $e = InvalidCnpException::invalidFormat('abc');
    expect($e->value)->toBe('abc');
    expect($e->reason)->toBe(InvalidCnpReason::InvalidFormat);

    $e = InvalidCnpException::invalidGender('0850314121238');
    expect($e->reason)->toBe(InvalidCnpReason::InvalidGender);

    $e = InvalidCnpException::invalidDate('1851314121230');
    expect($e->reason)->toBe(InvalidCnpReason::InvalidDate);

    $e = InvalidCnpException::invalidCounty('1850314001230', '00');
    expect($e->reason)->toBe(InvalidCnpReason::InvalidCounty);

    $e = InvalidCnpException::defunctCounty('1800101471000', '47');
    expect($e->reason)->toBe(InvalidCnpReason::DefunctCounty);

    $e = InvalidCnpException::invalidChecksum('1850314011233');
    expect($e->reason)->toBe(InvalidCnpReason::InvalidChecksum);
});

it('extends DomainException so callers can catch broadly', function (): void {
    expect(InvalidCnpException::invalidFormat('x'))->toBeInstanceOf(\DomainException::class);
});

/** A consumer's subclass: the CNP exception is the one concrete exception left open to extension. */
final class SubclassedCnpException extends InvalidCnpException
{
}

it('builds the subclass a factory is called on, so a subclass does not get its parent back', function (): void {
    // The factories used `new self`, which names the class the method is written in,
    // so SubclassedCnpException::invalidFormat() returned a plain InvalidCnpException
    // and a `catch (SubclassedCnpException)` never matched it. `new static` builds
    // the class the call names; the base constructor is final, so every subclass
    // accepts the same arguments.
    $built = [
        SubclassedCnpException::invalidFormat('abc'),
        SubclassedCnpException::invalidGender('0850314121238'),
        SubclassedCnpException::invalidDate('1851314121230'),
        SubclassedCnpException::invalidCounty('1850314001230', '00'),
        SubclassedCnpException::defunctCounty('1800101471000', '47'),
        SubclassedCnpException::invalidSequence('1850314010008'),
        SubclassedCnpException::invalidChecksum('1850314011233'),
    ];

    foreach ($built as $e) {
        expect($e)->toBeInstanceOf(SubclassedCnpException::class);
    }
    expect($built[0]->reason)->toBe(InvalidCnpReason::InvalidFormat);
});

it('appends the supplied explanation to the complete CNP failure message', function (string $factory): void {
    $plain = InvalidCnpException::$factory('synthetic')->getMessage();
    $detail = 'Additional context.';
    expect($plain)->not->toBe('')->and($plain)->toBe(trim($plain))
        ->and(InvalidCnpException::$factory('synthetic', $detail)->getMessage())->toBe($plain.' '.$detail);
})->with(['invalidGender', 'invalidDate']);
