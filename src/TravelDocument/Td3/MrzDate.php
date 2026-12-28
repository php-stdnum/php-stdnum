<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\TravelDocument\Td3;

use InvalidArgumentException;
use LogicException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * Six YYMMDD positions with optional unknown birth-date digits, never a century.
 * Calendar possibility is distinct from an actual civil date or expiry status.
 * Sources, rules and limitations: docs/reference/travel.md#icao-td3-mrz.
 *
 * @link https://www.icao.int/sites/default/files/publications/DocSeries/9303_p3_cons_en.pdf §4.8
 */
final readonly class MrzDate
{
    private SensitiveParameterValue $date;

    /** @throws InvalidArgumentException when no calendar date can match the text. */
    public function __construct(#[SensitiveParameter] string $value)
    {
        if (! self::isPossible($value)) {
            throw new InvalidArgumentException('MRZ date requires a possible six-position YYMMDD pattern.');
        }
        $this->date = new SensitiveParameterValue($value);
    }

    /** Explicit disclosure of all six original positions, including unknowns. */
    public function value(): string
    {
        /** @var string */
        return $this->date->getValue();
    }

    public function precision(): DatePrecision
    {
        $value = $this->value();

        return match (true) {
            $value === '<<<<<<' => DatePrecision::Unknown,
            str_contains($value, '<') => DatePrecision::Partial,
            default => DatePrecision::Complete,
        };
    }

    /** @internal Does any Gregorian date match the encoded positions? */
    public static function isPossible(#[SensitiveParameter] string $value): bool
    {
        if (preg_match('/\A[0-9<]{6}\z/', $value) !== 1) {
            return false;
        }
        // A matching YY divisible by four permits a leap year. YY=00 may be
        // 2000 rather than 1900; this tests possibility without selecting either.
        $leap = false;
        for ($year = 0; $year < 100; $year += 4) {
            if (self::matches(substr($value, 0, 2), sprintf('%02d', $year))) {
                $leap = true;
                break;
            }
        }
        for ($month = 1; $month <= 12; $month++) {
            if (! self::matches(substr($value, 2, 2), sprintf('%02d', $month))) {
                continue;
            }
            $length = match ($month) {
                2 => $leap ? 29 : 28,
                4, 6, 9, 11 => 30,
                default => 31,
            };
            for ($day = 1; $day <= $length; $day++) {
                if (self::matches(substr($value, 4, 2), sprintf('%02d', $day))) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function matches(#[SensitiveParameter] string $pattern, #[SensitiveParameter] string $candidate): bool
    {
        return ($pattern[0] === '<' || $pattern[0] === $candidate[0])
            && ($pattern[1] === '<' || $pattern[1] === $candidate[1]);
    }

    /** @return array{date: string} */
    public function __debugInfo(): array
    {
        return ['date' => '[REDACTED]'];
    }

    /** @return array<never, never> */
    public function __serialize(): array
    {
        throw new LogicException('MRZ date native serialization is disabled.');
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(#[SensitiveParameter] array $data): void
    {
        throw new LogicException('MRZ date native deserialization is disabled.');
    }
}
