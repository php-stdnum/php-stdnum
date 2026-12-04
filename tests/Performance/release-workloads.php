<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DE\Vat;
use Stdnum\DE\WIdNr;
use Stdnum\Detection\Scope;
use Stdnum\EU\Eori;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Iban;
use Stdnum\Global\IbanFormat;
use Stdnum\Global\Isbn13;
use Stdnum\Global\Isbn13Format;
use Stdnum\Global\Lei;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\Stdnum;

// Synthetic controls from the ISBN, DE VAT, IBAN and RO CNP unit-test vectors.
const RELEASE_ISBN = '9780000000002';
const RELEASE_VAT = '135792460';
const RELEASE_IBAN_DE = 'DE07401814727825685140';
const RELEASE_IBAN_RO = 'RO15GEHCTW43I06B9PUJ2ZWL';
const RELEASE_CNP = '1850314011238';

/** Prepare a repeating stream of four accepted and four rejected inputs. */
function releaseBatch(int $size, DateTimeImmutable $now): Closure
{
    $cnp = static fn (string $value): bool => Cnp::isValid($value, $now);
    $cycle = [
        [Isbn13::isValid(...), RELEASE_ISBN], [Vat::isValid(...), '89113245'],
        [Iban::isValid(...), RELEASE_IBAN_DE], [$cnp, '1910229121239'],
        [Vat::isValid(...), 'DE 135,792 460'], [Isbn13::isValid(...), '9780000000003'],
        [$cnp, RELEASE_CNP], [Iban::isValid(...), 'RO800EHCTW43I06B9PUJ2ZWL'],
    ];

    return static function () use ($cycle, $size): int {
        $valid = 0;
        for ($i = 0; $i < $size; $i++) {
            [$validate, $value] = $cycle[$i % 8];
            $valid += (int) $validate($value);
        }

        return $valid;
    };
}

function releaseWorkloads(DateTimeImmutable $now): array
{
    // ISBN-13's 9790 specimen is the ISMN Agency illustration. IBAN vectors
    // use independently constructed BBANs and MOD97 controls (SWIFT release 103).
    // CNP reports wrong width and non-digits through the same format reason.
    $cases = [
        'isbn13' => [Isbn13::class, [
            'compact' => [RELEASE_ISBN, null], 'formatted' => ['978-0-0000-0000-2', null],
            'checksum' => ['9780000000003', 'invalid_checksum'], 'length' => ['978000000000', 'invalid_length'],
            'format' => ['978A000000002', 'invalid_format'], 'component' => ['9790260000438', 'invalid_component'],
        ]],
        'de-vat' => [Vat::class, [
            'compact' => [RELEASE_VAT, null], 'formatted' => ['DE 135,792 460', null],
            'prefixed' => ['DE'.RELEASE_VAT, null], 'checksum' => ['123456789', 'invalid_checksum'],
            'length' => ['89113245', 'invalid_length'], 'format' => ['89113245X', 'invalid_format'],
        ]],
        'iban-de' => [Iban::class, [
            'compact' => [RELEASE_IBAN_DE, null], 'formatted' => ['DE07 4018 1472 7825 6851 40', null],
            'checksum' => ['DE08401814727825685140', 'invalid_checksum'], 'length' => ['DE0440181472782568514', 'invalid_length'],
            'format' => ['DE59A01814727825685140', 'invalid_format'], 'component' => ['ZZ07401814727825685140', 'invalid_component'],
        ]],
        'iban-ro' => [Iban::class, [
            'compact' => [RELEASE_IBAN_RO, null], 'formatted' => ['RO15 GEHC TW43 I06B 9PUJ 2ZWL', null],
            'checksum' => ['RO16GEHCTW43I06B9PUJ2ZWL', 'invalid_checksum'], 'length' => ['RO17GEHCTW43I06B9PUJ2ZW', 'invalid_length'],
            'format' => ['RO800EHCTW43I06B9PUJ2ZWL', 'invalid_format'],
        ]],
        'ro-cnp' => [Cnp::class, [
            'compact' => [RELEASE_CNP, null], 'formatted' => ['1 85 03 14 01 123 8', null],
            'checksum' => ['1850314011233', 'invalid_checksum'], 'length' => ['185031401123', 'invalid_format'],
            'format' => ['1850314A11238', 'invalid_format'], 'date' => ['1910229121239', 'invalid_date'],
            'county' => ['1850314001230', 'invalid_county'],
        ]],
    ];

    $rows = [];
    foreach ($cases as $type => [$class, $inputs]) {
        foreach ($inputs as $path => [$input, $reason]) {
            $name = $type.'.isValid.'.$path;
            $actual = $class === Cnp::class ? Cnp::check($input, $now) : $class::check($input);
            if ($actual?->value !== $reason) {
                throw new RuntimeException('Unexpected rejection path for '.$name);
            }
            $valid = $reason === null;
            $run = $class === Cnp::class
                ? static fn (): bool => Cnp::isValid($input, $now)
                : static fn (): bool => $class::isValid($input);
            $rows[$name] = [2000, $run, $valid];
        }
    }

    $isbn = Isbn13::parse(RELEASE_ISBN);
    $iban = Iban::parse(RELEASE_IBAN_RO);
    $cnp = Cnp::parse(RELEASE_CNP, $now);
    $rows += [
        'isbn13.parse' => [2000, static fn () => Isbn13::parse(RELEASE_ISBN) instanceof Isbn13, true],
        'isbn13.parse.compact' => [2000, static fn () => Isbn13::parse('978-0-0000-0000-2')->compact(), RELEASE_ISBN],
        'isbn13.check.compact' => [2000, static fn () => Isbn13::check(RELEASE_ISBN), null],
        'isbn13.check.checksum' => [2000, static fn () => Isbn13::check('9780000000003'), GenericInvalidReason::InvalidChecksum],
        'isbn13.format.masked' => [2000, static fn () => $isbn->format(Isbn13Format::Masked), '9***********2'],
        'iban-ro.format.separated' => [2000, static fn () => $iban->format(IbanFormat::Separated), 'RO15 GEHC TW43 I06B 9PUJ 2ZWL'],
        'ro-cnp.age' => [2000, static fn () => $cnp->getAgeInYears($now), 41],
        // Frozen independent seed-42 anchors from the native Faker tests.
        'isbn13.fake.compact' => [1000, static fn () => Isbn13::fake(seed: 42, now: $now)->compact(), '9780648615262'],
        'iban-ro.fake.compact' => [1000, static fn () => Iban::fake(country: 'RO', seed: 42, now: $now)->compact(), 'RO82PLWR6I9MVH8VQB7IOL0G'],
        'ro-cnp.fake.compact' => [1000, static fn () => Cnp::fake(seed: 42, now: $now)->compact(), '2700925426704'],
    ];

    // The German VAT body also fits the W-IdNr. base and prefixed EORI.
    // The Austrian fixture satisfies IBAN and LEI in two different MOD97 orders.
    foreach ([
        'detect.de.country' => [120, 'DE'.RELEASE_VAT, Scope::country(Iso::DE), [Vat::class, WIdNr::class]],
        'detect.de.kind-vat' => [80, 'DE'.RELEASE_VAT, Scope::kind(Kind::Vat), [Vat::class]],
        'detect.de.everything' => [10, 'DE'.RELEASE_VAT, Scope::everything(), [Vat::class, WIdNr::class, Eori::class]],
        'detect.iban-lei.everything' => [10, 'AT100000000000000144', Scope::everything(), [Iban::class, Lei::class]],
    ] as $name => [$iterations, $input, $scope, $expected]) {
        $detect = static fn () => Stdnum::detect($input, $scope, $now);
        $list = $detect();
        if (array_column($list->all(), 'id') !== $expected
            || ($name === 'detect.iban-lei.everything' && (! $list->isAmbiguous() || $list->best() !== null))) {
            throw new RuntimeException('Unexpected candidate set for '.$name);
        }
        $rows[$name] = [$iterations, static fn (): int => count($detect()), count($expected)];
    }

    foreach ([1000, 10000] as $size) {
        $rows['batch.'.$size] = [3, releaseBatch($size, $now), intdiv($size, 2)];
    }

    return $rows;
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if ($argc !== 4 || ! ctype_digit($argv[2]) || ! in_array($argv[3], ['0', '1'], true)) {
        throw new InvalidArgumentException('Usage: php release-workloads.php AUTOLOAD REPETITION 0|1');
    }
    require $argv[1];
    $rows = releaseWorkloads(new DateTimeImmutable('2026-06-15T12:00:00Z'));
    $names = array_keys($rows);
    $rep = (int) $argv[2];
    $offset = $rep % count($names);
    $names = array_merge(array_slice($names, $offset), array_slice($names, 0, $offset));
    if ($rep % 2 === 1) {
        $names = array_reverse($names);
    }

    $results = [];
    foreach ($names as $name) {
        [$iterations, $operation, $expected] = $rows[$name];
        if ($argv[3] === '1') {
            $iterations = 1;
        }
        $warmup = min(50, max(1, intdiv($iterations, 10)));
        for ($i = 0; $i < $warmup; $i++) {
            if ($operation() !== $expected) {
                throw new RuntimeException('Unexpected warmup result for '.$name);
            }
        }
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; $i++) {
            if ($operation() !== $expected) {
                throw new RuntimeException('Unexpected measured result for '.$name);
            }
        }
        $mean = (hrtime(true) - $start) / $iterations;
        $results[$name] = ['iterations' => $iterations, 'warmup' => $warmup, 'mean_ns' => $mean];
    }
    echo json_encode($results, JSON_THROW_ON_ERROR).PHP_EOL;
}
