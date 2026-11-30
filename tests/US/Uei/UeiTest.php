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
use Stdnum\US\InvalidUeiException;
use Stdnum\US\Uei;

it('applies the source-qualified Uei representations and boundaries', function (): void {
    expect(class_exists(Uei::class))->toBeTrue();
    // GSA's one-based weighted ASCII contributions sum to 22, then reduce to 6.
    expect(Uei::check('ZZZXZZTXZZX6'))->toBeNull();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/us-uei.json');
    expect($rows)->toHaveCount(223);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Uei::check($row['input']))->toBe($reason)
            ->and(Uei::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Uei::corroboration())->toBe([Corroboration::Checksum]);
});

it('preserves canonical Uei text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Uei::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Uei::class, 'N9JAWEY8SJD5', 'n9jawey8sjd5', 'N9JAWEY8SJD4', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Uei::parse('N9JAWEY8SJD5'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reduces the GSA weighted contributions at the single-digit boundary', function (): void {
    // P has ASCII residue zero. At positions one and three, U contributes five each.
    foreach (['PPPPPPPPPPP0', 'YPPPPPPPPPP9', 'UPUPPPPPPPP1'] as $valid) {
        expect(Uei::check($valid))->toBeNull();
        $wrong = substr($valid, 0, 11).(((int) $valid[11] + 1) % 10);
        expect(Uei::check($wrong))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('draws the UEI first and fifth positions from their distinct seeded alphabets', function (): void {
    // Independent GSA reference outputs exercise a fifth-position A and a leading 1.
    foreach ([0 => '9074MJLNFK88', 13 => 'KC21A03CJVN5', 116 => 'YVBQY0PLGNU3', 531 => '1XNSCN1EFX46'] as $seed => $expected) {
        try {
            $number = Uei::fake(seed: $seed);
        } catch (InvalidUeiException $exception) {
            test()->fail('The UEI Faker rejected its own reference construction: '.$exception->getMessage());
        }
        expect($number->compact() === $expected)->toBeTrue();
    }
});
