<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** @return array<string, array{class-string, class-string, string}> */
function geographicTypes(): array
{
    $types = [];
    foreach (['AU\\Abn', 'AU\\Acn', 'AU\\Arbn', 'NO\\Organisasjonsnummer', 'US\\Ssn', 'US\\Ein', 'GB\\Nino', 'US\\Itin', 'CH\\Ahv', 'US\\Atin'] as $name) {
        $types[$name] = ['Stdnum\\'.$name, 'Stdnum\\Tests\\'.$name.'\\TestVectors', strtolower(str_replace('\\', '.', $name))];
    }

    return $types;
}

/** @return array<string, array{class-string, string}> */
function geographicFakers(): array
{
    $fakers = [];
    foreach (geographicTypes() as [$class, $vectors, $id]) {
        if ($id !== 'ch.ahv') {
            $fakers[$id] = [$class, $id];
        }
    }

    return $fakers;
}

/** Independent left-to-right arithmetic, never a production checksum helper. */
function geographicSum(string $digits, array $weights): int
{
    $sum = 0;
    foreach ($weights as $index => $weight) {
        $sum += (ord($digits[$index]) - 48) * $weight;
    }

    return $sum;
}

/** An expected successful native operation must fail an assertion if it throws. */
function geographicValue(Closure $operation): mixed
{
    try {
        return $operation();
    } catch (Throwable $error) {
        test()->fail('Expected structural success, received '.$error::class.'.');
    }
}

it('implements each independently specified geographic validator', function (string $class, string $vectors, string $id): void {
    expect(class_exists($class))->toBeTrue('The source-qualified validator must exist.');
    foreach ($vectors::VALID as $value) {
        $number = geographicValue(fn () => $class::parse($value));
        expect($class::check($value))->toBeNull()
            ->and($class::isValid($value))->toBeTrue()
            ->and($class::tryParse($value))->toBeInstanceOf($class)
            ->and($number->value())->toBe($value)
            ->and($number->compact())->toBe($value)
            ->and((string) $number)->toBe($value)
            ->and(json_encode($number))->toBe('"'.$value.'"');
    }
    $constants = (new ReflectionClass($vectors))->getConstants();
    foreach (['FORMAT', 'LENGTH', 'COMPONENT', 'CHECKSUM'] as $kind) {
        $reason = constant(GenericInvalidReason::class.'::Invalid'.ucfirst(strtolower($kind)));
        foreach ($constants['INVALID_'.$kind] ?? [] as $value) {
            expect($class::check($value))->toBe($reason)
                ->and($class::isValid($value))->toBeFalse()
                ->and($class::tryParse($value))->toBeNull();
            try {
                $class::parse($value);
                test()->fail('Invalid input was accepted.');
            } catch (InvalidNumberException $exception) {
                expect($exception::class)->toBe(substr($class, 0, strrpos($class, '\\') + 1).'Invalid'.substr($class, strrpos($class, '\\') + 1).'Exception')
                    ->and($exception->reason)->toBe($reason)
                    ->and($exception->value)->toBe($value);
            }
        }
    }
    expect($class::corroboration())->toBe(in_array($id, ['au.abn', 'au.acn', 'au.arbn', 'ch.ahv', 'no.organisasjonsnummer'], true) ? [Corroboration::Checksum] : []);
})->with(geographicTypes());

it('keeps canonical strings and explicitly pinned native presentation', function (string $class, string $vectors, string $id): void {
    expect(class_exists($class))->toBeTrue();
    $value = $vectors::VALID[0];
    $separated = [
        'au.abn' => '18 123 456 789', 'au.acn' => '123 456 780', 'au.arbn' => '123 456 780',
        'no.organisasjonsnummer' => '100 000 008', 'us.ssn' => '001-01-0001', 'us.ein' => '20-1000001',
        'gb.nino' => 'AB 12 34 56 A', 'us.itin' => '900-50-0000', 'ch.ahv' => '756.1234.5678.97', 'us.atin' => '900-93-0000',
    ][$id];
    $enum = $class.'Format';
    $number = geographicValue(fn () => $class::parse(" \t".$separated."\n"));
    expect($number->compact())->toBe($value)
        ->and($number->format())->toBe($value)
        ->and($number->format(constant($enum.'::Separated')))->toBe($separated)
        // A number that can belong to a person hides every character.
        ->and($number->format(constant($enum.'::Masked')))->toBe(in_array($id, ['au.acn', 'au.arbn', 'no.organisasjonsnummer'], true)
            ? $value[0].'*******'.$value[8]
            : str_repeat('*', strlen($value)));
    if ($id === 'gb.nino') {
        expect($class::parse(strtolower($separated))->compact())->toBe($value);
    }
})->with(geographicTypes());

it('implements each independently qualified geographic faker', function (string $class, string $id): void {
    expect(is_a($class, Fakeable::class, true))->toBeTrue('A qualified native Faker must be implemented.');
    $now = new DateTimeImmutable('2026-06-15 12:00:00 UTC');
    $otherNow = new DateTimeImmutable('1800-01-01 UTC');
    expect(array_map(fn (ReflectionParameter $parameter): string => $parameter->getName(), (new ReflectionMethod($class, 'fake'))->getParameters()))->toBe(['seed', 'now']);
    for ($seed = 0; $seed < 2000; $seed++) {
        $value = geographicValue(fn () => $class::fake(seed: $seed, now: $now))->compact();
        expect($class::fake(seed: $seed, now: $now)->compact())->toBe($value)
            ->and($class::fake(seed: $seed, now: $otherNow)->compact())->toBe($value)
            ->and($class::fake(seed: $seed + 4294967296)->compact())->toBe($value)
            ->and($class::check($value))->toBeNull();
        $body = substr($value, 0, -1);
        switch ($id) {
            case 'au.abn':
                $residue = geographicSum(substr($value, 2), [3, 5, 7, 9, 11, 13, 15, 17, 19]) % 89;
                expect(strlen($value))->toBe(11)
                    ->and($residue >= 11 && $residue <= 88)->toBeTrue()
                    ->and((int) substr($value, 0, 2))->toBe(99 - $residue)
                    ->and((geographicSum($value, [10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19]) - 10) % 89)->toBe(0);
                break;
            case 'au.acn':
            case 'au.arbn':
                expect(strlen($value))->toBe(9)
                    ->and((geographicSum($body, [8, 7, 6, 5, 4, 3, 2, 1]) + (int) $value[8]) % 10)->toBe(0);
                break;
            case 'no.organisasjonsnummer':
                $residue = geographicSum($body, [3, 2, 7, 6, 5, 4, 3, 2]) % 11;
                expect(strlen($value))->toBe(9)->and($residue)->not->toBe(1)
                    ->and((geographicSum($body, [3, 2, 7, 6, 5, 4, 3, 2]) + (int) $value[8]) % 11)->toBe(0);
                break;
            case 'us.ssn':
                $area = (int) substr($value, 0, 3);
                expect(strlen($value))->toBe(9)->and($area >= 1 && $area <= 899 && $area !== 666)->toBeTrue()
                    ->and((int) substr($value, 3, 2))->toBeBetween(1, 99)
                    ->and((int) substr($value, 5))->toBeBetween(1, 9999);
                break;
            case 'us.ein':
                expect(strlen($value))->toBe(9)->and(substr($value, 0, 2))->toBe('20')
                    ->and(str_contains('1234589', $value[2]))->toBeTrue()->and(ctype_digit($value))->toBeTrue();
                break;
            case 'gb.nino':
                expect(substr($value, 0, 2))->toBe('AB')->and(strlen($value))->toBe(9)
                    ->and(ctype_digit(substr($value, 2, 6)))->toBeTrue()->and(str_contains('ABCD', $value[8]))->toBeTrue();
                break;
            case 'us.itin':
            case 'us.atin':
                $group = (int) substr($value, 3, 2);
                $allowed = array_merge(range(50, 65), range(70, 88), range(90, 92), range(94, 99));
                expect(strlen($value))->toBe(9)->and($value[0])->toBe('9')
                    ->and($id === 'us.atin' ? $group === 93 : in_array($group, $allowed, true))->toBeTrue()
                    ->and((int) substr($value, 5))->toBeBetween(1, 9999);
        }
    }
    mt_srand(731);
    $expected = mt_rand();
    mt_srand(731);
    $class::fake(seed: 42);
    expect(mt_rand())->toBe($expected);
    mt_srand();
    foreach (['42', 1.5, true, []] as $badSeed) {
        expect(fn () => $class::fake(seed: $badSeed))->toThrow(TypeError::class);
    }
    expect($class::fake(42, $now)->compact())->toBe($class::fake(seed: 42, now: $now)->compact());
})->with(geographicFakers());

it('keeps AHV validator only until the issuer generation policy is established', function (): void {
    expect(class_exists(Stdnum\CH\Ahv::class))->toBeTrue()
        ->and(is_a(Stdnum\CH\Ahv::class, Fakeable::class, true))->toBeFalse()
        ->and(method_exists(Stdnum\CH\Ahv::class, 'fake'))->toBeFalse();
});

it('accepts exactly the issuer ABN congruence including both ambiguous representatives', function (): void {
    expect(class_exists(Stdnum\AU\Abn::class))->toBeTrue();
    $bodies = [];
    for ($suffix = 0; $suffix < 1000; $suffix++) {
        $body = sprintf('%09d', $suffix);
        $residue = geographicSum($body, [3, 5, 7, 9, 11, 13, 15, 17, 19]) % 89;
        $bodies[$residue] ??= $body;
    }
    expect($bodies)->toHaveCount(89);
    $accepted = 0;
    foreach ($bodies as $residue => $body) {
        for ($pair = 0; $pair < 100; $pair++) {
            $expected = ($pair - 10 + $residue) % 89 === 0;
            expect(Stdnum\AU\Abn::isValid(sprintf('%02d', $pair).$body))->toBe($expected);
            $accepted += (int) $expected;
        }
    }
    expect($accepted)->toBe(100);
});

it('enumerates all ITIN and ATIN groups independently with zero and positive serials', function (): void {
    expect(class_exists(Stdnum\US\Itin::class))->toBeTrue()->and(class_exists(Stdnum\US\Atin::class))->toBeTrue();
    $groups = array_merge(range(50, 65), range(70, 88), range(90, 92), range(94, 99));
    foreach (range(0, 99) as $group) {
        foreach (['0000', '0001', '9999'] as $serial) {
            $value = '900'.sprintf('%02d', $group).$serial;
            expect(Stdnum\US\Itin::isValid($value))->toBe(in_array($group, $groups, true))
                ->and(Stdnum\US\Atin::isValid($value))->toBe($group === 93);
        }
    }
});

it('preserves seeded NINO serials and both ends of the suffix alphabet', function (): void {
    expect(Stdnum\GB\Nino::fake(seed: 0)->compact())->toBe('AB266429A')
        ->and(Stdnum\GB\Nino::fake(seed: 5)->compact())->toBe('AB689774D');
});

it('enumerates the exact positional NINO alphabets and prohibited pairs', function (): void {
    expect(class_exists(Stdnum\GB\Nino::class))->toBeTrue();
    foreach (range('A', 'Z') as $first) {
        foreach (range('A', 'Z') as $second) {
            $allowed = ! in_array($first, ['D', 'F', 'I', 'Q', 'U', 'V'], true)
                && ! in_array($second, ['D', 'F', 'I', 'O', 'Q', 'U', 'V'], true)
                && ! in_array($first.$second, ['BG', 'GB', 'KN', 'NK', 'NT', 'TN', 'ZZ'], true);
            foreach (['A', 'D', 'E'] as $suffix) {
                expect(Stdnum\GB\Nino::isValid($first.$second.'000000'.$suffix))->toBe($allowed && $suffix !== 'E');
            }
        }
    }
});
