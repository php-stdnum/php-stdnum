<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Gs1\Internal;

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Gln;
use Stdnum\Global\Gtin14;
use Stdnum\Global\Internal\Gs1KeyChecksum;
use Stdnum\Global\Sscc;
use Stdnum\Gs1\InvalidElementStringException;

/** @internal Component values already satisfy the dictionary width and character repertoire. */
final class Linter
{
    public static function check(#[\SensitiveParameter] string $linter, #[\SensitiveParameter] string $ai, #[\SensitiveParameter] string $part): void
    {
        if ($linter === 'csum') {
            if (! self::checksum($ai, $part)) {
                throw new InvalidElementStringException(GenericInvalidReason::InvalidChecksum);
            }

            return;
        }
        if ($linter === 'csumalpha') {
            self::checkModelPair($part);

            return;
        }
        if (in_array($linter, ['yymmdd', 'yymmd0', 'yyyymmdd'], true)) {
            $year = (int) substr($part, 0, -4);
            $month = (int) substr($part, -4, 2);
            $day = (int) substr($part, -2);
            // Only the leap cycle matters. YY dates use the January 2026 edition's century window.
            // Shifting either two- or four-digit years by a full 400-year cycle
            // also represents year 0000 in checkdate()'s positive-year domain.
            $calendarYear = $year + 400;
            if (! checkdate($month, $day === 0 && $linter === 'yymmd0' ? 1 : $day, $calendarYear)) {
                throw new InvalidElementStringException(GenericInvalidReason::InvalidDate);
            }

            return;
        }
        $ok = match ($linter) {
            'iso4217' => in_array($part, IsoCodes::CURRENCIES, true),
            'iso3166' => in_array($part, IsoCodes::COUNTRIES, true),
            'iso3166999' => $part === '999' || in_array($part, IsoCodes::COUNTRIES, true),
            'iso3166alpha2' => isset(IsoCodes::COUNTRIES[$part]),
            'gcppos1' => preg_match('/\A[0-9]{4}/', $part) === 1,
            'gcppos2' => preg_match('/\A.[0-9]{4}/', $part) === 1,
            'yesno' => $part === '0' || $part === '1',
            'hyphen' => $part === '-',
            'zero' => (int) $part === 0,
            'nonzero' => (int) $part !== 0,
            'nozeroprefix' => $part[0] !== '0',
            'winding' => in_array($part, ['0', '1', '9'], true),
            'iso5218' => in_array($part, ['0', '1', '2', '9'], true),
            'importeridx' => preg_match('/\A[A-Za-z0-9_-]\z/', $part) === 1,
            'mediatype' => ($part >= '01' && $part <= '10') || $part >= '80',
            // The numeric company prefix cannot supply a nondigit. Exclude the control pair.
            'hasnondigit' => ! ctype_digit(substr($part, 0, -2)),
            'hh' => $part <= '23',
            'mi', 'ss' => $part <= '59',
            'hhmi' => substr($part, 0, 2) <= '23' && substr($part, 2) <= '59',
            'latitude' => $part <= '1800000000',
            'longitude' => $part <= '3600000000',
            'pcenc' => preg_match('/%(?![0-9A-Fa-f]{2})/', $part) === 0,
            'posinseqslash' => preg_match('~\A[1-9]/[1-9]\z~', $part) === 1 && $part[0] <= $part[2],
            'pieceoftotal' => substr($part, 0, 2) !== '00' && substr($part, 0, 2) <= substr($part, 2),
            default => throw new InvalidElementStringException(GenericInvalidReason::UnsupportedIdentifierClass),
        };
        if (! $ok) {
            throw new InvalidElementStringException(GenericInvalidReason::InvalidComponent);
        }
    }

    private static function checkModelPair(#[\SensitiveParameter] string $part): void
    {
        // §§3.9.13–14 require a GCP of at least four digits, a reference and a check pair.
        $length = strlen($part) - 2;
        if ($length < 5) {
            throw new InvalidElementStringException(GenericInvalidReason::InvalidLength);
        }
        // §7.9.5 Tables 7-18/19 assign indices in these orders.
        $dataAlphabet = '!"%&\'()*+,-./0123456789:;<=>?ABCDEFGHIJKLMNOPQRSTUVWXYZ_abcdefghijklmnopqrstuvwxyz';
        $checkAlphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $primes = [2, 3, 5, 7, 11, 13, 17, 19, 23, 29, 31, 37, 41, 43, 47, 53, 59, 61, 67, 71, 73, 79, 83];
        $sum = 0;
        for ($i = 0; $i < $length; $i++) {
            $sum += (int) strpos($dataAlphabet, $part[$i]) * $primes[$length - 1 - $i];
        }
        $index = $sum % 1021;
        $pair = $checkAlphabet[intdiv($index, 32)].$checkAlphabet[$index % 32];
        if (substr($part, -2) !== $pair) {
            throw new InvalidElementStringException(GenericInvalidReason::InvalidChecksum);
        }
    }

    private static function checksum(#[\SensitiveParameter] string $ai, #[\SensitiveParameter] string $part): bool
    {
        return match ($ai) {
            '00' => Sscc::isValid($part),
            '01', '02', '03', '8006', '8026' => Gtin14::isValid($part),
            '410', '411', '412', '413', '414', '415', '416', '417' => Gln::isValid($part),
            '253', '255', '8003', '8017', '8018' => Gs1KeyChecksum::isValid($part),
            // The GSIN is 17 digits. A zero on the left preserves every right-relative weight.
            '402' => Gs1KeyChecksum::isValid('0'.$part),
            default => throw new InvalidElementStringException(GenericInvalidReason::UnsupportedIdentifierClass),
        };
    }
}
