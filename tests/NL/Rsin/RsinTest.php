<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\NL\Rsin;
use Stdnum\NL\RsinFormat;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Rsin::class))->toBeTrue();
});

it('checks the issuing authority representation and independent lexical boundaries', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/nl-rsin.json');
    expect($rows)->toHaveCount(90);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Outcome::of(fn () => Rsin::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Rsin::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Rsin::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? str_replace(' ', '', $row['input']) : null);
    }
    expect(Rsin::check(str_repeat('9', 129)))->toBe(InputRejection::TooLarge)
        ->and(Rsin::corroboration())->toBe([Corroboration::Checksum]);
});

it('returns canonical text, masks on request, hides debug output and retains the redacted typed reason', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Rsin::class, '001212126', '0012 12 126', '001212125', Reason::InvalidChecksum)))->toBeNull();
    expect(Rsin::parse('001212126')->format(RsinFormat::Separated))->toBe('0012 12 126');
    $fields = array_values((array) Rsin::parse('001212126'));
    expect($fields)->toHaveCount(1)->and($fields[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independent first-draw anchors within the published formation domain', function (): void {
    $anchors = [
        42 => '858311537',
        -1 => '990983419',
        0 => '992235534',
        2 => '992652820',
        6 => '992760562',
        7 => '857567433',
        12 => '857587973',
    ];
    foreach ($anchors as $seed => $expected) {
        expect(Outcome::of(fn () => Rsin::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Rsin::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($expected);
    }
    mt_srand(121);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(121);
    expect(Outcome::of(fn () => Rsin::fake()->value()))->toBe(Outcome::of(fn () => Rsin::fake(seed: $seed)->value()))
        ->and(mt_rand())->toBe($next);
});
