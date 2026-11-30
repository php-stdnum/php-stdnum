<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\IN\Aadhaar;
use Stdnum\IN\AadhaarFormat;
use Stdnum\IN\InvalidAadhaarException;
use Stdnum\InputRejection;

beforeEach(function (): void {
    expect(class_exists(Aadhaar::class))->toBeTrue();
});

it('accepts the exact test UIDs published by UIDAI in compact and printed form', function (): void {
    // UIDAI, Testing Data, https://uidai.gov.in/en/data-and-download. Only the five test UIDs.
    foreach (['999941057058', '999971658847', '999933119405', '999955183433', '999990501894'] as $uid) {
        $groups = str_split($uid, 4);
        foreach ([$uid, implode('-', $groups), implode(' ', $groups)] as $input) {
            expect(Aadhaar::isValid($input))->toBeTrue()->and(Aadhaar::check($input))->toBeNull()
                ->and(Aadhaar::tryParse($input)?->value())->toBe($uid);
            $number = Aadhaar::parse($input);
            expect($number)->toBeInstanceOf(SensitiveIdentifier::class)
                ->and($number->compact())->toBe($uid)->and($number->format(AadhaarFormat::Raw))->toBe($uid)
                ->and($number->format())->toBe($number->compact())->and((string) $number)->toBe($number->compact())
                ->and($number->jsonSerialize())->toBe($number->compact())
                ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($number->compact(), JSON_THROW_ON_ERROR));
        }
    }
    expect(Aadhaar::corroboration())->toBe([Corroboration::Checksum]);
});

it('rejects malformed Aadhaar text with its exact reason', function (): void {
    $cases = [
        ['', Reason::InvalidFormat], ['99994105705', Reason::InvalidLength], ['9999410570580', Reason::InvalidLength],
        ['99994105705O', Reason::InvalidFormat], [' 999941057058', Reason::InvalidFormat],
        ["999941057058\n", Reason::InvalidFormat], ['９99941057058', Reason::InvalidFormat],
        ['9999-4105 7058', Reason::InvalidFormat], ['9999 4105-7058', Reason::InvalidFormat],
        ['999-94105-7058', Reason::InvalidFormat], ['99994105-7058', Reason::InvalidFormat],
        ['9999  4105 7058', Reason::InvalidFormat], ['9999.4105.7058', Reason::InvalidFormat],
        ['099941057058', Reason::InvalidComponent], ['199941057058', Reason::InvalidComponent],
        // Verhoeff detects every single-digit substitution and unequal adjacent transposition.
        ['999941057059', Reason::InvalidChecksum], ['999914057058', Reason::InvalidChecksum],
        [str_repeat('9', 128), Reason::InvalidLength], [str_repeat('9', 129), InputRejection::TooLarge],
    ];
    foreach ($cases as [$input, $reason]) {
        expect(Aadhaar::check($input))->toBe($reason)->and(Aadhaar::isValid($input))->toBeFalse()
            ->and(Aadhaar::tryParse($input))->toBeNull();
        expect(static fn () => Aadhaar::parse($input))->toThrow(
            function (InvalidAadhaarException $error) use ($reason): void {
                expect($error->reason)->toBe($reason)->and($error->value)->toBe('[redacted]')
                    ->and($error->getPrevious())->toBeNull();
            }
        );
    }
});

it('selects only prepublished UIDAI test numbers using one portable draw', function (): void {
    // First mulberry32 output, floor(output * 5), applied to the five UIDAI rows in publication order.
    $seeds = [-1 => '999990501894', 0 => '999971658847', 6 => '999933119405', 7 => '999941057058',
        42 => '999955183433', 4294967296 => '999971658847'];
    foreach ($seeds as $seed => $expected) {
        expect(Aadhaar::fake(seed: $seed)->value())->toBe($expected)
            ->and(Aadhaar::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }

    mt_srand(1984);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(1984);
    expect(Aadhaar::fake()->value())->toBe(Aadhaar::fake(seed: $seed)->value())
        ->and(mt_rand())->toBe($next);
});

it('protects Aadhaar private storage, errors, and native disclosure boundaries', function (): void {
    $uid = '999941057058';
    $number = new Aadhaar($uid);
    expect($number->__debugInfo())->toBe([])->and(get_object_vars($number))->toBeEmpty()
        ->and(print_r($number, true))->not->toContain($uid)
        ->and(var_export($number, true))->not->toContain($uid);
    expect(unserialize(serialize($number))->compact())->toBe($number->compact());
    expect(static fn () => $number->__unserialize(['value' => []]))->toThrow(InvalidArgumentException::class);
    foreach ([Aadhaar::class, InvalidAadhaarException::class] as $class) {
        foreach ((new ReflectionClass($class))->getMethods() as $method) {
            if ($method->getDeclaringClass()->name === $class) {
                foreach ($method->getParameters() as $param) {
                    expect($param->getAttributes(SensitiveParameter::class))->not->toBeEmpty();
                }
            }
        }
    }
    $input = $uid.'!';
    expect(static fn () => Aadhaar::parse($input))->toThrow(function (InvalidAadhaarException $error) use ($input): void {
        expect($error->getMessage())->not->toContain($input)
            ->and(json_encode($error, JSON_THROW_ON_ERROR))->not->toContain($input);
    });
});
