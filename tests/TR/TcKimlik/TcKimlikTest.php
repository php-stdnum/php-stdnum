<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\TR\InvalidTcKimlikException;
use Stdnum\TR\TcKimlik;

it('accepts each parity-compatible tenth digit on both generated body boundaries', function (): void {
    // The portable RNG endpoints draw the minimum and maximum 3-led bodies.
    foreach ([-0x6D2B79F5 => '300000000', 394144346 => '399999999'] as $seed => $body) {
        $generate = fn () => TcKimlik::fake(seed: $seed);
        expect($generate)->not->toThrow(InvalidTcKimlikException::class);
        expect(str_starts_with($generate()->compact(), $body))->toBeTrue();
        $sum = array_sum(str_split($body));
        foreach (range(0, 9) as $tenth) {
            $last = ($sum + $tenth) % 10;
            $reason = $last % 2 === 0 ? null : GenericInvalidReason::InvalidChecksum;
            expect(TcKimlik::check($body.$tenth.$last))->toBe($reason)
                ->and(TcKimlik::check($body.$tenth.(($last + 2) % 10)))->toBe(GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('applies the source-qualified TcKimlik representations and boundaries', function (): void {
    expect(class_exists(TcKimlik::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/tr-tckimlik.json');
    expect($rows)->toHaveCount(107);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(TcKimlik::check($row['input']))->toBe($reason)
            ->and(TcKimlik::isValid($row['input']))->toBe($row['valid']);
    }
    expect(TcKimlik::corroboration())->toBe([Corroboration::Checksum]);
});

it('preserves canonical TcKimlik text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(TcKimlik::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(TcKimlik::class, '82345678902', '82345678902', '8234567890X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) TcKimlik::parse('82345678902'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
