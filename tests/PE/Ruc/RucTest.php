<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\PE\Ruc;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Ruc::class))->toBeTrue();
});

it('checks the SUNAT receipt field and every residue including controls zero and one', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/pe-ruc.json');
    expect($rows)->toHaveCount(41);
    foreach ($rows as $row) {
        expect(Ruc::isValid($row['input']))->toBe($row['valid'])
            ->and(Ruc::check($row['input']) === null)->toBe($row['valid']);
        if ($row['valid']) {
            expect(Outcome::of(fn () => Ruc::parse($row['input'])->compact()))->toBe($row['input']);
        }
    }
    expect(Ruc::check('00000000'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Ruc::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Ruc::check('20100066603 '))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Ruc::corroboration())->toBe([Corroboration::Checksum]);
});

it('protects the RUC across native and explicit disclosure surfaces', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Ruc::class, '20100066603', '20100066603', '20100066604', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    expect(array_values((array) Ruc::parse('20100066603'))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('constructs the documented entity profile with one portable draw', function (): void {
    foreach ([0 => '20266429208', 1 => '20627073942', 42 => '20601103754', -1 => '20896422619', 23 => '20092722661', 14056 => '20000071502'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Ruc::fake(seed: $seed)->value()))->toBe($canonical)
            ->and(Outcome::of(fn () => Ruc::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($canonical);
    }
    mt_srand(101);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(101);
    expect(Outcome::of(fn () => Ruc::fake()->value()))->toBe(Outcome::of(fn () => Ruc::fake(seed: $seed)->value()))
        ->and(mt_rand())->toBe($next);
});
