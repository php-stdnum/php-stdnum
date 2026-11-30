<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\NL\Brin;
use Stdnum\NL\BrinFormat;
use Stdnum\NL\InvalidBrinException;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the Dutch institutional field apart from a site or pupil identifier', function (): void {
    expect(class_exists(Brin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/nl-brin.json');
    expect($rows)->toHaveCount(65);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Brin::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Brin::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Brin::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Brin::corroboration())->toBe([]);
});

it('preserves the public institution code in explicit and implicit formats', function (): void {
    expect(class_exists(Brin::class))->toBeTrue();
    foreach ([new Brin('06SS'), Brin::parse('06SS')] as $code) {
        expect($code->value)->toBe('06SS')->and($code->value())->toBe('06SS')->and($code->compact())->toBe('06SS')
            ->and($code->format())->toBe('06SS')->and($code->format(BrinFormat::Raw))->toBe('06SS')
            ->and($code->format(BrinFormat::Masked))->toBe('****')
            ->and((string) $code)->toBe('06SS')->and($code->jsonSerialize())->toBe('06SS')
            ->and(json_encode($code, JSON_THROW_ON_ERROR))->toBe('"06SS"');
    }
    foreach (['06SS00' => GenericInvalidReason::InvalidLength, '06Ss' => GenericInvalidReason::InvalidFormat,
        str_repeat('Z', 129) => InputRejection::TooLarge] as $invalid => $reason) {
        expect(Brin::check($invalid))->toBe($reason)
            ->and(Brin::tryParse($invalid))->toBeNull()->and(Brin::isValid($invalid))->toBeFalse();
        try {
            Brin::parse($invalid);
            test()->fail('Malformed BRIN must throw.');
        } catch (InvalidBrinException $error) {
            expect($error->reason)->toBe($reason)->and($error->getMessage())->not->toBe('')->not->toContain($invalid);
        }
    }
});

it('selects only the two documented fictional schools with one portable draw', function (): void {
    expect(class_exists(Brin::class))->toBeTrue();
    foreach ([0 => '06SS', 1 => '10SS', 2 => '10SS', 42 => '10SS', 87 => '06SS', -1 => '10SS', 2147483647 => '06SS'] as $seed => $expected) {
        expect(Outcome::of(fn () => Brin::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Brin::fake(seed: $seed, now: new DateTimeImmutable('2001-02-03'))->value()))->toBe($expected);
    }
});
