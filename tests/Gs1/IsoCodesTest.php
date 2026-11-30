<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Gs1\ElementString;
use Stdnum\Gs1\InvalidElementStringException;
use Stdnum\Gs1\Representation;
use Stdnum\Gs1\Validation;

require_once __DIR__.'/AcceptedMessage.php';

// Membership digests are independent source observations (GS1 element strings). Every
// numeric triple and every uppercase pair is exercised through the public API.
it('accepts exactly the edition-qualified country and currency populations', function (): void {
    $digits = array_map(fn (int $i): string => sprintf('%03d', $i), range(0, 999));
    $letters = [];
    foreach (range('A', 'Z') as $first) {
        foreach (range('A', 'Z') as $second) {
            $letters[] = $first.$second;
        }
    }
    foreach ([
        ['3910', $digits, '1', 178, '6ece03867eeb9757a3b571632c4be58fa6c6d43c3c68e9af6c70b41a164cab99'],
        ['422', $digits, '', 249, 'f5fb3856f30041f6eeec3618c1df74ce208805fd5703d7f67177f219eccff202'],
        ['4307', $letters, '', 249, 'e1c950d24ceb933ac49eaa44de8d1a7ffb6bf40bfe519a5a99d791cb50332197'],
    ] as [$ai, $candidates, $suffix, $count, $digest]) {
        $accepted = [];
        foreach ($candidates as $code) {
            try {
                ElementString::fromElements([[$ai, $code.$suffix]], Validation::Qualified);
                $accepted[] = $code;
            } catch (InvalidElementStringException $error) {
                expect($error->reason)->toBe(GenericInvalidReason::InvalidComponent);
            }
        }
        expect($accepted)->toHaveCount($count)
            ->and(hash('sha256', implode(' ', $accepted)))->toBe($digest);
    }
});

it('preserves catalog components and amounts in each supported representation', function (): void {
    $pairs = [['421', '004000AZ'], ['422', '158'], ['424', '248'], ['426', '826'],
        ['4307', 'FR'], ['4317', 'AU']];
    foreach (['423', '425'] as $ai) {
        for ($count = 1; $count <= 5; $count++) {
            $pairs[] = [$ai, str_repeat('004', $count)];
        }
    }
    foreach (range(0, 9) as $digit) {
        $pairs[] = ['391'.$digit, '008000001'];
        $pairs[] = ['393'.$digit, '710001230'];
        $pairs[] = ['703'.$digit, '004NONNUMERIC'];
        // §7.9.1: body ending in one has weighted sum 3 and check digit 7.
        $pairs[] = ['703'.$digit, '9990000000000017'];
    }
    foreach (['999', '963', '396', '532', '978'] as $currency) {
        $pairs[] = ['3911', $currency.'000000000000001'];
    }
    foreach ($pairs as [$ai, $value]) {
        $message = gs1AcceptedElements([[$ai, $value]], Validation::Qualified);
        foreach (Representation::cases() as $representation) {
            $wire = $message->encode($representation);
            expect(gs1AcceptedParse($wire, $representation, Validation::Qualified)->elements())
                ->toBe([[$ai, $value]]);
        }
    }
});

it('checks every optional country and only interprets a processor GLN after the sentinel', function (): void {
    $cases = [['421', '999A', GenericInvalidReason::InvalidComponent],
        ['422', '001', GenericInvalidReason::InvalidComponent],
        ['4307', 'EU', GenericInvalidReason::InvalidComponent], ['4317', 'XK', GenericInvalidReason::InvalidComponent],
        ['4307', 'fr', GenericInvalidReason::InvalidComponent], ['4317', 'AN', GenericInvalidReason::InvalidComponent]];
    foreach (['423', '425'] as $ai) {
        for ($position = 0; $position < 5; $position++) {
            $values = array_fill(0, 5, '004');
            $values[$position] = '999';
            $cases[] = [$ai, implode('', $values), GenericInvalidReason::InvalidComponent];
        }
    }
    foreach (range(0, 9) as $digit) {
        $cases[] = ['391'.$digit, '9751', GenericInvalidReason::InvalidComponent];
        $cases[] = ['393'.$digit, '0001', GenericInvalidReason::InvalidComponent];
        $cases[] = ['703'.$digit, '000X', GenericInvalidReason::InvalidComponent];
        $cases[] = ['703'.$digit, '999ABC', GenericInvalidReason::InvalidFormat];
        $cases[] = ['703'.$digit, '999000000000017', GenericInvalidReason::InvalidLength];
        $cases[] = ['703'.$digit, '9990000000000018', GenericInvalidReason::InvalidChecksum];
    }
    foreach ($cases as [$ai, $value, $expected]) {
        $pairs = [[$ai, $value]];
        expect(gs1AcceptedElements($pairs, Validation::Structural)->elements())->toBe($pairs);
        try {
            ElementString::fromElements($pairs, Validation::Qualified);
            test()->fail('Expected qualified catalog or embedded GLN rejection.');
        } catch (InvalidElementStringException $error) {
            expect($error->reason)->toBe($expected);
        }
    }
});
