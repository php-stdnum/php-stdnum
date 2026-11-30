<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Gs1\ElementString;
use Stdnum\Gs1\InvalidElementStringException;
use Stdnum\Gs1\Representation;
use Stdnum\Gs1\Validation;

require __DIR__.'/../../vendor/autoload.php';

$counts = [];
foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as [$profile, $ai, $value, $predefined, $expected]) {
    $scope = $profile === 'qualified' ? Validation::Qualified : Validation::Structural;
    $pairs = [[$ai, $value], ['90', 'Z']];
    $text = '('.$ai.')'.$value.'(90)Z';
    $body = $ai.$value.($predefined ? '' : "\x1d").'90Z';
    $scanner = ']C1'.$body;
    if ($expected !== 'accept') {
        // Raw framing may resegment invalid data, so use explicit input boundaries.
        foreach ([
            fn () => ElementString::fromElements([[$ai, $value]], $scope),
            fn () => ElementString::parse('('.$ai.')'.$value, Representation::Parenthesized, $scope),
        ] as $call) {
            try {
                $call();
                throw new RuntimeException("Unexpected acceptance for AI {$ai} in {$profile}");
            } catch (InvalidElementStringException $e) {
                if ($expected !== 'reject' && $e->reason->value !== $expected) {
                    throw new RuntimeException("Unexpected {$e->reason->value} for AI {$ai} in {$profile}");
                }
            }
        }
        $label = $profile.'_'.$expected;
        $counts[$label] = ($counts[$label] ?? 0) + 1;
        continue;
    }
    // Duplicated internal AIs need equal values under the entity association rule.
    if ($ai === '90' && $scope === Validation::Qualified) {
        $pairs[1] = ['91', 'Z'];
        $text = '('.$ai.')'.$value.'(91)Z';
        $body = $ai.$value."\x1d91Z";
        $scanner = ']C1'.$body;
    }
    $made = ElementString::fromElements($pairs, $scope);
    $cases = [
        [Representation::Parenthesized, $text], [Representation::ElementString, $body],
    ];
    if (strlen($body) <= 48) {
        $cases[] = [Representation::Gs1128Scanner, $scanner];
    } else {
        foreach ([
            fn () => $made->encode(Representation::Gs1128Scanner),
            fn () => ElementString::parse($scanner, Representation::Gs1128Scanner, $scope),
        ] as $call) {
            try {
                $call();
                throw new RuntimeException("Scanner overflow accepted for AI {$ai}");
            } catch (InvalidElementStringException $e) {
                if ($e->reason->value !== 'invalid_length') {
                    throw $e;
                }
            }
        }
        $counts['scanner_overflow'] = ($counts['scanner_overflow'] ?? 0) + 1;
    }
    foreach ($cases as [$format, $wire]) {
        $read = ElementString::parse($wire, $format, $scope);
        if ($made->encode($format) !== $wire || $read->elements() !== $pairs || $read->encode($format) !== $wire) {
            throw new RuntimeException("Conversion disagrees for AI {$ai} in {$format->name}");
        }
    }
    $label = $profile.'_accept';
    $counts[$label] = ($counts[$label] ?? 0) + 1;
    $counts['wire_roundtrips'] = ($counts['wire_roundtrips'] ?? 0) + count($cases);
}
echo json_encode($counts, JSON_THROW_ON_ERROR), "\n";
