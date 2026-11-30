<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AT\Firmenbuchnummer;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the issuer-derived at-businessid vectors', function (): void {
    expect(class_exists(Firmenbuchnummer::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/at-businessid.json');
    expect($rows)->toHaveCount(330);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Firmenbuchnummer::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Firmenbuchnummer::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Firmenbuchnummer::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Firmenbuchnummer::corroboration())->toBe([Corroboration::Checksum]);
});

it('preserves at-businessid explicitly and protects its implicit disclosure', function (): void {
    expect(class_exists(Firmenbuchnummer::class))->toBeTrue();
    foreach (['0a' => '0a', '000000a' => '0a', '000017A' => '17a', 'FN17 A' => '17a', '900003i' => '900003i'] as $spelling => $canonical) {
        expect(Outcome::of(fn () => Firmenbuchnummer::parse($spelling)->compact()))->toBe($canonical);
    }
    expect(Outcome::of(fn () => Disclosure::verify(Firmenbuchnummer::class, '17a', 'FN 000017-a', '17b', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Firmenbuchnummer::parse('FN 000017-a'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
