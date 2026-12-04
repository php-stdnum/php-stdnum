<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Enum\Gender;

use function Stdnum\RO\Cnp\Functions\calculateAge;
use function Stdnum\RO\Cnp\Functions\calculateAgeAt;
use function Stdnum\RO\Cnp\Functions\extractBirthDate;
use function Stdnum\RO\Cnp\Functions\extractGender;
use function Stdnum\RO\Cnp\Functions\isValidCnp;

use Stdnum\Tests\RO\Cnp\TestVectors;

it('isValidCnp matches Cnp::isValid', function (): void {
    expect(isValidCnp('1850314011238'))->toBeTrue();
    expect(isValidCnp('1850314011233'))->toBeFalse();
});

it('extractBirthDate returns DateTimeImmutable for valid CNPs', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $d = extractBirthDate('1850314011238', now: $now);
    expect($d)->not->toBeNull();
    expect($d->format('Y-m-d'))->toBe('1985-03-14');
    expect(extractBirthDate('invalid'))->toBeNull();
});

it('extractGender returns Gender for valid CNPs', function (): void {
    expect(extractGender('1850314011238'))->toBe(Gender::Male);
    expect(extractGender('2901105224561'))->toBe(Gender::Female);
    expect(extractGender('invalid'))->toBeNull();
});

it('calculateAge returns years int', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    expect(calculateAge('1850314011238', now: $now))->toBe(41);
    expect(calculateAge('invalid'))->toBeNull();
});

it('calculateAgeAt uses the provided reference date', function (): void {
    $at = new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC'));
    expect(calculateAgeAt('1850314011238', $at))->toBe(14);
});

it('calculateAgeAt clamps a reference before the birth date to 0', function (): void {
    // 1850314011238 is born 1985-03-14; a 1900 reference must not report 85.
    $beforeBirth = new DateTimeImmutable('1900-01-01', new DateTimeZone('UTC'));
    expect(calculateAgeAt('1850314011238', $beforeBirth))->toBe(0);
});

it('calculates procedural age on the local calendar day', function (string $day, int $years): void {
    $cnp = '5081204401231'; // Synthetic birth on 2008-12-04.
    $reference = new DateTimeImmutable($day);
    $validationDay = new DateTimeImmutable('2008-12-04 UTC');

    expect(calculateAge($cnp, now: $reference))->toBe($years)
        ->and(calculateAgeAt($cnp, at: $reference, now: $validationDay))->toBe($years);
})->with([
    ['2026-12-04 00:30 Europe/Bucharest', 18],
    ['2026-12-03 23:30 America/New_York', 17],
]);

it('validates at now before measuring age at the separate reference', function (): void {
    $cnp = '5081204401231';
    $beforeBirth = new DateTimeImmutable('2008-12-03 UTC');
    $birthday = new DateTimeImmutable('2026-12-04 UTC');

    expect(calculateAgeAt($cnp, at: $birthday, now: $beforeBirth))->toBeNull()
        ->and(calculateAgeAt($cnp, at: $beforeBirth, now: $birthday))->toBe(0)
        ->and(calculateAgeAt('invalid', at: $birthday, now: $birthday))->toBeNull();
});

it('uses the preferred county-specific reading in the procedural helpers', function (string $value, string $birth, int $years): void {
    $now = new DateTimeImmutable('2026-12-04 UTC');
    expect(isValidCnp($value, now: $now))->toBeTrue()
        ->and(extractBirthDate($value, now: $now)?->format('Y-m-d'))->toBe($birth)
        ->and(calculateAge($value, now: $now))->toBe($years)
        ->and(calculateAgeAt($value, at: $now, now: $now))->toBe($years);
})->with([
    ['7080615471238', '2008-06-15', 18],
    ['7080615481235', '1908-06-15', 118],
]);

it('answers false when its functions file is probed as a class name, instead of declaring the functions twice', function (): void {
    // src/RO/Cnp/Functions.php is loaded by Composer's autoload.files and also sits
    // under the PSR-4 prefix, so class_exists('Stdnum\RO\Cnp\Functions') made the
    // autoloader include it a second time and PHP stopped with "Cannot redeclare
    // function" — a fatal error no try/catch can intercept (Portability and shared primitives; PSR-4 §2.4:
    // an autoloader "MUST NOT raise errors of any level"). The probe runs in a
    // child process because, unfixed, it ends that process.
    $code = 'require '.var_export(dirname(__DIR__, 3).'/vendor/autoload.php', true).';'
        .' var_export(class_exists("Stdnum\\\\RO\\\\Cnp\\\\Functions"));'
        .' echo " ", Stdnum\RO\Cnp\Functions\isValidCnp("1850314011238") ? "valid" : "invalid";';
    $proc = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    expect(proc_close($proc))->toBe(0, $stderr)
        ->and($stdout)->toBe('false valid');
});
