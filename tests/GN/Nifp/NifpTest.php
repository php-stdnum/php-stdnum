<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\GN\Nifp;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Nifp field and its boundaries', function (): void {
    expect(class_exists(Nifp::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/gn-nifp.json');
    expect($rows)->toHaveCount(88);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Nifp::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nifp::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nifp::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Nifp::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Nifp::class, 'fake'))->toBeTrue();
});

it('preserves the Nifp field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Nifp::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nifp::class, '000000422', '000-000-422', '000000423', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Nifp::parse('000000422'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independently computed Nifp seed anchors with either clock', function (): void {
    expect(class_exists(Nifp::class))->toBeTrue();
    $anchors = [0 => '339786287', 1 => '664366549', 2 => '760825844', 42 => '640993374', 87 => '141631937', -1 => '906780358', 2147483647 => '486188279'];
    foreach ($anchors as $seed => $expected) {
        expect(Outcome::of(fn () => Nifp::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Nifp::fake(seed: $seed, now: new DateTimeImmutable('2000-01-01'))->value()))->toBe($expected);
    }
});
