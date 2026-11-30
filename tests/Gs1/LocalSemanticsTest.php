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

/** Return only the verdict so a failed assertion never prints field data. */
function gs1LocalReason(string $ai, string $value, Validation $mode = Validation::Qualified): ?GenericInvalidReason
{
    try {
        ElementString::fromElements([[$ai, $value]], $mode);

        return null;
    } catch (InvalidElementStringException $e) {
        return $e->reason;
    }
}

it('checks only the fourth UIC character against the importer index set', function (): void {
    // §3.8.18 and Table 7-20. The UIC and Extension 1 can contain punctuation.
    $allowed = array_merge(range('A', 'Z'), range('a', 'z'), str_split('0123456789-_'));
    $x = '!"%&\'()*+,-./0123456789:;<=>?ABCDEFGHIJKLMNOPQRSTUVWXYZ_abcdefghijklmnopqrstuvwxyz';
    for ($byte = 0; $byte <= 255; $byte++) {
        $char = chr($byte);
        $structural = str_contains($x, $char) ? null : GenericInvalidReason::InvalidFormat;
        $qualified = in_array($char, $allowed, true) ? null : ($structural ?? GenericInvalidReason::InvalidComponent);
        expect(gs1LocalReason('7040', '1!%'.$char, Validation::Structural))->toBe($structural)
            ->and(gs1LocalReason('7040', '1!%'.$char))->toBe($qualified);
    }
});

it('applies the two digit AIDC media table including its local use range', function (): void {
    // §3.8.23 Tables 3-11 and 3-12. 11–79 are reserved for future assignments.
    $allowed = [...range(1, 10), ...range(80, 99)];
    for ($i = 0; $i < 100; $i++) {
        $value = sprintf('%02d', $i);
        expect(gs1LocalReason('7241', $value, Validation::Structural))->toBeNull()
            ->and(gs1LocalReason('7241', $value))->toBe(in_array($i, $allowed, true) ? null : GenericInvalidReason::InvalidComponent);
    }
});

it('verifies the GS1 model check pair with every position of the worked example', function (): void {
    // Figure 7-15, §§7.9.5 and 3.9.13–14. Sum 24521 gives remainder 17 and pair 2K.
    // For n zeros, Table 7-18 gives 13 times the sum of the first n primes.
    // Check every permitted body width independently before the mixed-character specimen.
    $pairsByLength = ['DE', 'JP', 'RL', 'ZB', 'AR', 'NJ', '38', 'J9', '2Z', 'LG', '7N', 'V7', 'M9', 'E5', '9F', '6D', '45', '4B', '65'];
    foreach ($pairsByLength as $index => $pair) {
        expect(gs1LocalReason('8013', str_repeat('0', $index + 5).$pair))->toBeNull();
    }
    $specimen = '1987654Ad4X4bL5ttr2310c2K';
    foreach (['8013', '8014'] as $ai) {
        expect(gs1LocalReason($ai, $specimen))->toBeNull();
        for ($i = 0; $i < strlen($specimen); $i++) {
            $modified = $specimen;
            $modified[$i] = $specimen[$i] === '0' ? '1' : '0';
            expect($modified !== $specimen)->toBeTrue()
                ->and(gs1LocalReason($ai, $modified, Validation::Structural))->toBeNull()
                ->and(gs1LocalReason($ai, $modified))->toBe(GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('requires the model or grouping reference between the prefix and check characters', function (): void {
    // §1.2.3.3 minimum GCP 4; §§3.9.13–14 require a reference preceding the check pair.
    foreach (['8013', '8014'] as $ai) {
        foreach (['2', '22', '1236M', '12349Z'] as $short) {
            expect(gs1LocalReason($ai, $short))->toBe(GenericInvalidReason::InvalidLength);
        }
        expect(gs1LocalReason($ai, '123A0G6'))->toBe(GenericInvalidReason::InvalidComponent);
    }
    // Independent reductions of Table 7-18 values (5 right-relative prime weights).
    foreach (['0000!CL', '0000/DC', '0000AEE', '1234_HN', '0123zJG', '0000(4)QA'] as $witness) {
        expect(gs1LocalReason('8013', $witness))->toBeNull()
            ->and(gs1LocalReason('8014', $witness))->toBeNull();
    }
    foreach (['00000DE', '12345678901234567890123NT'] as $numericBody) {
        expect(gs1LocalReason('8013', $numericBody))->toBeNull()
            ->and(gs1LocalReason('8014', $numericBody))->toBe(GenericInvalidReason::InvalidComponent)
            ->and(gs1LocalReason('8014', $numericBody, Validation::Structural))->toBeNull();
    }
});

it('allows removable base64url padding only at the end of a complete encoded quantum', function (): void {
    // §3.9.19/Table 7-22 and Digital Signatures Guideline 1.1.0 p33 name RFC 4648 §5.
    // "f" and "fo" are its §10 octet vectors. §3.5 leaves pad-bit rejection optional.
    foreach (Validation::cases() as $mode) {
        foreach (['Zg==', 'Zm8=', 'YQ==', '_w==', '-_8=', 'Zh==', 'Zm9=', str_repeat('A', 86).'=='] as $value) {
            expect(gs1LocalReason('8030', $value, $mode))->toBeNull();
        }
        foreach (['a==', 'AA=', 'AAAA=', 'AAA==', 'AA===', 'A=B=', '=', 'AA==!'] as $value) {
            expect(gs1LocalReason('8030', $value, $mode))->toBe(GenericInvalidReason::InvalidFormat);
        }
        expect(gs1LocalReason('8030', str_repeat('A', 90), $mode))->toBeNull();
    }
});

it('round trips qualified local fields and their separators through all representations', function (): void {
    foreach ([['7040', '0!%_'], ['7241', '01'], ['8013', '00000DE'], ['8014', '0000AEE'], ['8030', 'YQ==']] as [$ai, $value]) {
        $pairs = [[$ai, $value], ['90', '0']];
        $message = gs1AcceptedElements($pairs, Validation::Qualified);
        $raw = $ai.$value."\x1d900";
        foreach (Representation::cases() as $representation) {
            $expected = match ($representation) {
                Representation::Parenthesized => '('.$ai.')'.$value.'(90)0',
                Representation::ElementString => $raw,
                Representation::Gs1128Scanner => ']C1'.$raw,
            };
            expect($message->encode($representation) === $expected)->toBeTrue()
                ->and(gs1AcceptedParse($expected, $representation, Validation::Qualified)->elements() === $pairs)->toBeTrue();
        }
    }
});
