<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\Passport;
use Stdnum\GB\PassportFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Tests\GB\Passport\TestVectors;

it('completes every public GB passport surface for all independent positive grammar fixtures', function (): void {
    $cases = array_values(array_filter(TestVectors::expectations()['cases'], static fn (array $row): bool => $row['valid']));
    expect($cases)->toHaveCount(86);
    foreach ($cases as $row) {
        $value = $row['input'];
        $unexpected = null;
        $observed = [];
        try {
            $observed[] = [Passport::check($value), Passport::isValid($value)];
            foreach ([new Passport($value), Passport::parse($value), Passport::tryParse($value)] as $number) {
                $observed[] = [$number?->value(), $number?->compact(), $number?->format(PassportFormat::Raw),
                    $number?->format(), $number?->format(PassportFormat::Masked), (string) $number,
                    $number?->jsonSerialize(), json_encode($number, JSON_THROW_ON_ERROR)];
            }
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull();
        $expected = [$value, $value, $value, $value, '*********', $value, $value, json_encode($value, JSON_THROW_ON_ERROR)];
        expect($observed)->toBe([[null, true], $expected, $expected, $expected]);
    }
});

it('completes independent GB Faker anchors with canonical generated values', function (): void {
    $fixture = TestVectors::expectations()['faker'];
    foreach ([$fixture[0], $fixture[31]] as $row) {
        $unexpected = null;
        $observed = null;
        try {
            $number = Passport::fake(seed: $row['seed']);
            $observed = [$number->value(), $number->compact(), $number->format(PassportFormat::Raw),
                $number->format(), (string) $number, $number->jsonSerialize(), json_encode($number, JSON_THROW_ON_ERROR)];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($unexpected)->toBeNull()->and($observed)->toBe([$row['value'], $row['value'], $row['value'],
            $row['value'], $row['value'], $row['value'], json_encode($row['value'], JSON_THROW_ON_ERROR)]);
    }
});

it('keeps all independent malformed GB passport reason probes nonthrowing', function (): void {
    $cases = array_values(array_filter(TestVectors::expectations()['cases'], static fn (array $row): bool => ! $row['valid']));
    expect($cases)->toHaveCount(54);
    foreach ($cases as $row) {
        $unexpected = null;
        $observed = null;
        try {
            $observed = [Passport::check($row['input']), Passport::isValid($row['input']), Passport::tryParse($row['input'])];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        $reason = $row['reason'] === 'input_too_large' ? InputRejection::TooLarge : GenericInvalidReason::from($row['reason']);
        expect($unexpected)->toBeNull()->and($observed)->toBe([$reason, false, null]);
    }
});
