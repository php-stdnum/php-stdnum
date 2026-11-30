<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Gs1\Internal;

use SensitiveParameter;
use Stdnum\GenericInvalidReason;
use Stdnum\Gs1\InvalidElementStringException;
use Stdnum\Gs1\Representation;
use Stdnum\InputRejection;
use Stdnum\Support\InputBound;

/** @internal Representation boundaries from GS1 General Specifications 26.0, §§5.4.4.3 and 7.8. */
final class Wire
{
    private const GS = "\x1d";
    private const SCANNER_PREFIX = ']C1';
    private const MAX_SCANNER_DATA = 48;

    /** @return list<array{string,string}> */
    public static function read(#[SensitiveParameter] string $input, #[SensitiveParameter] Representation $representation): array
    {
        if ($representation === Representation::Gs1128Scanner) {
            if (! str_starts_with($input, self::SCANNER_PREFIX)) {
                throw new InvalidElementStringException(GenericInvalidReason::InvalidFormat);
            }
            $input = substr($input, strlen(self::SCANNER_PREFIX));
            self::checkScannerLength($input);
        }

        $length = strlen($input);
        $offset = 0;
        $pairs = [];
        while ($offset < $length) {
            if ($representation === Representation::Parenthesized) {
                if (preg_match('/\G\((?<ai>[0-9]{2,4})\)/', $input, $header, 0, $offset) !== 1) {
                    throw new InvalidElementStringException(GenericInvalidReason::InvalidFormat);
                }
                $ai = $header['ai'];
                $offset += strlen($ai) + 2;
                $next = strpos($input, '(', $offset);
                $end = $next === false ? $length : $next;
            } else {
                $ai = self::readAi($input, $offset);
                $offset += strlen($ai);
                $width = Fields::predefinedLength($ai);
                if ($width === null) {
                    $next = strpos($input, self::GS, $offset);
                    $end = $next === false ? $length : $next;
                } else {
                    $end = $offset + $width;
                    if ($end > $length) {
                        throw new InvalidElementStringException(GenericInvalidReason::InvalidLength);
                    }
                }
            }
            $pairs[] = [$ai, substr($input, $offset, $end - $offset)];
            $offset = $end;
            // §7.8 requires readers to tolerate one separator after any element.
            if ($representation !== Representation::Parenthesized && ($input[$offset] ?? null) === self::GS) {
                $offset++;
            }
        }

        return $pairs;
    }

    private static function readAi(#[SensitiveParameter] string $input, int $offset): string
    {
        foreach ([2, 3, 4] as $width) {
            $ai = substr($input, $offset, $width);
            if (Fields::recognized($ai)) {
                return $ai;
            }
        }

        throw new InvalidElementStringException(GenericInvalidReason::InvalidFormat);
    }

    /** @param list<array{string,string}> $pairs */
    public static function write(#[SensitiveParameter] array $pairs, #[SensitiveParameter] Representation $representation): string
    {
        $data = '';
        $separator = '';
        foreach ($pairs as $pair) {
            $ai = $pair[0];
            $value = $pair[1];
            if ($representation === Representation::Parenthesized) {
                // In this unescaped representation '(' starts the next AI.
                if (str_contains($value, '(')) {
                    throw new InvalidElementStringException(GenericInvalidReason::InvalidFormat);
                }
                $data .= '('.$ai.')'.$value;
            } else {
                $data .= $separator.$ai.$value;
                $separator = Fields::predefinedLength($ai) === null ? self::GS : '';
            }
        }
        if ($representation === Representation::Gs1128Scanner) {
            self::checkScannerLength($data);

            return self::SCANNER_PREFIX.$data;
        }
        if (InputBound::exceeds($data)) {
            throw new InvalidElementStringException(InputRejection::TooLarge);
        }

        return $data;
    }

    private static function checkScannerLength(#[SensitiveParameter] string $data): void
    {
        if (strlen($data) > self::MAX_SCANNER_DATA) {
            throw new InvalidElementStringException(GenericInvalidReason::InvalidLength);
        }
    }
}
