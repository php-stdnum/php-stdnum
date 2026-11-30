<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Postal\PostalFormat;

// The country identifier references distinguish issued specimens from synthetic lexical tests.
dataset('Asian and eastern European postal routes', [
    'th.postcode' => [Stdnum\TH\Postcode::class, '10110', ['10200', '10501', '10002'], ['33978', '64099', '17976', '98449']],
    'vn.postal_code' => [Stdnum\VN\PostalCode::class, '11517', ['10046', '47816', '01000'], ['26642', '60110', '08863', '98277']],
    'pk.postcode' => [Stdnum\PK\Postcode::class, '09001', ['44000', '44001', '08911'], ['26642', '60110', '08863', '98277']],
    'bd.postcode' => [Stdnum\BD\Postcode::class, '1340', ['4000', '1000', '1207'], ['2664', '6011', '0886', '9827']],
    'lk.postcode' => [Stdnum\LK\Postcode::class, '00100', ['20000', '00500', '01000'], ['26642', '60110', '08863', '98277']],
    'kh.postal_code' => [Stdnum\KH\PostalCode::class, '010201', ['010000', '010200', '120209', '141006'], ['076607', '160275', '032157', '255693']],
    'ua.postcode' => [Stdnum\UA\Postcode::class, '01055', ['15432', '01001'], ['26642', '60110', '08863', '98277']],
    'kz.postcode' => [Stdnum\KZ\Postcode::class, 'Z00Y5M3', ['010013', '040905', '910405', 'L16T0H2', 'M28X5F8', 'z00y5m7'], ['Z26A2D4', 'Z60L8R1', 'Z08G2X3', 'Z98O4K0']],
    'rs.pak' => [Stdnum\RS\Pak::class, '456769', ['142515', '563052', '442440'], ['266429', '601103', '088630', '982774']],
    'ge.postcode' => [Stdnum\GE\Postcode::class, '0160', ['0102', '0100'], ['2664', '6011', '0886', '9827']],
    'uz.postcode' => [Stdnum\UZ\Postcode::class, '100123', ['100000', '140101'], ['144635', '188143', '121521', '237760']],
]);

it('preserves the national routing specimens on every textual surface', function (string $class, string $raw, array $examples): void {
    $code = $class::parse($raw);
    expect($code->value)->toBe($raw)
        ->and($code->value())->toBe($raw)
        ->and($code->compact())->toBe($raw)
        ->and((string) $code)->toBe($raw)
        ->and(json_encode($code, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
        ->and($code->format())->toBe($raw)
        ->and($code->format(PostalFormat::Separated))->toBe($raw)
        ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
        ->and($class::corroboration())->toBe($class === Stdnum\UZ\Postcode::class ? [Stdnum\Contract\Corroboration::RegionTable] : []);
    foreach ($examples as $example) {
        expect($class::check($example))->toBeNull()
            ->and($class::tryParse($example)?->compact())->toBe(strtoupper($example));
    }
})->with('Asian and eastern European postal routes');

it('refuses non-field bytes, oversized input and incorrect postal widths', function (string $class, string $raw): void {
    foreach (['', $raw."\n", ' '.$raw, substr($raw, 0, 2).'-'.substr($raw, 2), '０'.substr($raw, 1)] as $input) {
        expect($class::isValid($input))->toBeFalse()
            ->and($class::check($input))->toBe(GenericInvalidReason::InvalidFormat);
        try {
            $class::parse($input);
            test()->fail('Invalid postal input parsed.');
        } catch (InvalidNumberException $e) {
            $parts = explode('\\', $class);
            expect($e::class)->toBe($parts[0].'\\'.$parts[1].'\\Invalid'.$parts[2].'Exception')
                ->and($e->value)->toBe($input);
        }
    }
    expect($class::check('12'))->toBe(GenericInvalidReason::InvalidLength)
        ->and($class::check('123456789'))->toBe(GenericInvalidReason::InvalidLength)
        ->and($class::check(str_repeat('!', 129)))->toBe(InputRejection::TooLarge);
})->with('Asian and eastern European postal routes');

it('generates the independently computed country seed anchors irrespective of clock', function (string $class, string $raw, array $examples, array $anchors): void {
    foreach (array_combine([0, 42, -42, 362], $anchors) as $seed => $expected) {
        expect($class::fake(seed: $seed)->compact())->toBe($expected)
            ->and($class::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and($class::isValid($expected))->toBeTrue();
    }
})->with('Asian and eastern European postal routes');

it('distinguishes Kazakhstan property and office fields at their exact positions', function (): void {
    expect(Stdnum\KZ\Postcode::fake(seed: 1)->compact())->toBe('Z62A5Z9');
    expect(Stdnum\KZ\Postcode::parse('z00y5m3')->compact())->toBe('Z00Y5M3')
        ->and(Stdnum\KZ\Postcode::parse('010013')->compact())->toBe('010013');
    foreach (['A00000', '0000000', 'AB0Y5M3', 'A0BY5M3', 'A0015M3', 'A00YYM3', 'A00Y553', 'A00Y5MM', 'A00Y5M3,'] as $mixed) {
        expect(Stdnum\KZ\Postcode::check($mixed))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('checks Uzbek city and regional branch envelopes before looking at office digits', function (): void {
    expect(Stdnum\UZ\Postcode::fake(seed: 633175)->compact())->toBe('110000');
    foreach (['100000', '100999', '110000', '119999', '229999', '230000', '239999'] as $match) {
        expect(Stdnum\UZ\Postcode::check($match))->toBeNull();
    }
    foreach (['000000', '099999', '101000', '109999', '240000', '999999'] as $mismatch) {
        expect(Stdnum\UZ\Postcode::check($mismatch))->toBe(GenericInvalidReason::InvalidComponent);
    }
});

it('distinguishes historic widths, office numbers and supplemental address fields', function (): void {
    expect(Stdnum\VN\PostalCode::check('100000'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Stdnum\KH\PostalCode::check('12000'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Stdnum\TH\Postcode::check('10210-0299'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Stdnum\RS\Pak::check('24210'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Stdnum\RS\Pak::check('PAK 456769'))->toBe(GenericInvalidReason::InvalidFormat);
});
