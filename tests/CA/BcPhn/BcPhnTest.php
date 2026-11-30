<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\BcPhn;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified BcPhn field and its boundaries', function (): void {
    expect(class_exists(BcPhn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ca-bc-phn.json');
    expect($rows)->toHaveCount(216);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace(' ', '', $row['input']) : null;
        if ($expected !== null && strlen($expected) === 13) {
            $expected = substr($expected, 3);
        }
        expect(Outcome::of(fn () => BcPhn::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => BcPhn::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => BcPhn::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(BcPhn::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(BcPhn::class, 'fake'))->toBeTrue();
});

it('preserves the BcPhn field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(BcPhn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(BcPhn::class, '9698658215', '9698 658 215', '9698658214', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) BcPhn::parse('9698658215'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
