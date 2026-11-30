<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidRorException;
use Stdnum\Global\Ror;
use Stdnum\Global\RorFormat;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

beforeEach(function (): void {
    expect(class_exists(Ror::class))->toBeTrue();
});

it('reads the ROR issuer examples in all three documented forms', function (): void {
    // ROR's Identifier Pattern, Display, API single record and Data Structure (CC0, Research Organization Registry identifier).
    foreach (['02mhbdp94', '03yrm5c26', '00tjv0s33', '02k7v4d05'] as $core) {
        foreach ([$core, 'ror.org/'.$core, 'https://ror.org/'.$core] as $spelling) {
            $id = Outcome::of(fn () => Ror::parse($spelling));
            expect($id)->toBeInstanceOf(Ror::class);
            expect($id->value)->toBe($core)->and($id->value())->toBe($core)
                ->and($id->compact())->toBe($core)->and($id->format())->toBe($core)
                ->and((string) $id)->toBe($core)->and(json_decode(json_encode($id, JSON_THROW_ON_ERROR)))->toBe($core)
                ->and($id->format(RorFormat::Masked))->toBe('*********')
                ->and($id->format(RorFormat::Uri))->toBe('https://ror.org/'.$core)
                ->and(Ror::isValid($spelling))->toBeTrue()->and(Ror::tryParse($spelling)?->compact())->toBe($core)
                ->and(Ror::check($spelling))->toBeNull();
        }
    }
    expect(Ror::corroboration())->toBe([Corroboration::Checksum]);
});

it('requires the issued checksum pair even at the congruent MOD 97 boundaries', function (): void {
    // Six base-32 places interpreted as integers 0, 32, 65 and 2^30-1.
    foreach (['000000098', '000001002', '000002197', '0zzzzzz02'] as $constructed) {
        expect(Outcome::of(fn () => Ror::isValid($constructed)))->toBeTrue();
    }
    foreach (['000000001', '000001099', '000002100', '0zzzzzz99', '02mhbdp95', '02k7v4d50'] as $bad) {
        $uri = 'https://ror.org/'.$bad;
        expect(fn () => Ror::parse($uri))->toThrow(function (InvalidRorException $error) use ($uri, $bad): void {
            expect($error->reason)->toBe(GenericInvalidReason::InvalidChecksum)->and($error->value)->toBe($uri)
                ->and($error->getMessage())->not->toContain($bad);
        });
        expect(Ror::check($uri))->toBe(GenericInvalidReason::InvalidChecksum)
            ->and(Ror::isValid($bad))->toBeFalse()->and(Ror::tryParse($uri))->toBeNull();
    }
});

it('rejects other alphabets, widths and resolver envelopes', function (): void {
    foreach (['', '12mhbdp94', '02mhbdp9a', '02mhbdpa4', '02Mhbdp94', '0imhbdp94', '0lmhbdp94',
        '0omhbdp94', '0umhbdp94', '0|mhbdp94', '02mh-bdp94', '０2mhbdp94', ' 02mhbdp94', "02mhbdp94\n",
        'http://ror.org/02mhbdp94', 'https://ROR.org/02mhbdp94', 'https://orcid.org/02mhbdp94',
        'https://ror.org./02mhbdp94', 'https://ror.org:443/02mhbdp94', 'https://x@ror.org/02mhbdp94',
        'https://ror.org.evil/02mhbdp94', 'https://ror.org//02mhbdp94', 'ror.org/ror.org/02mhbdp94',
        'ror.org/%302mhbdp94', 'ror.org/02mhbdp94/', 'ror.org/02mhbdp94?x', 'ror.org/02mhbdp94#x'] as $bad) {
        expect(Outcome::of(fn () => Ror::check($bad)))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['02mhbdp9', '02mhbdp944', 'ror.org/01234567', str_repeat('0', 128)] as $bad) {
        expect(Ror::check($bad))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Ror::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
});

it('reproduces an independent mulberry32 and Crockford ROR construction', function (): void {
    // Independent JavaScript: one inclusive draw, radix-32 integer, 98 - (100*n mod 97).
    foreach ([-42 => '00gwyn945', -1 => '05azahb83', 0 => '01jt4yj27', 1 => '03qkbc413',
        7 => '0027e2p48', 35 => '001dfsx36', 42 => '03jmv2e47'] as $seed => $anchor) {
        expect(Outcome::of(fn () => Ror::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($anchor)
            ->and(Ror::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2099-12-31'))->compact())->toBe($anchor);
    }
    $digest = hash_init('sha256');
    for ($seed = -512; $seed < 512; $seed++) {
        $core = Ror::fake(seed: $seed)->compact();
        expect($core)->toMatch('/\A0[0-9a-hjkmnp-tv-z]{6}[0-9]{2}\z/D');
        $n = 0;
        foreach (str_split(substr($core, 1, 6)) as $i => $symbol) {
            $n += strpos('0123456789abcdefghjkmnpqrstvwxyz', $symbol) * (32 ** (5 - $i));
        }
        expect($n)->toBeLessThanOrEqual(200_000_000)
            ->and((int) substr($core, -2))->toBe(98 - (100 * $n) % 97);
        hash_update($digest, $core."\n");
    }
    expect(hash_final($digest))->toBe('21f32b27173716217ab84cd16ba26ef3c3a51b7c931f653348d574b66afc7f66');
});

it('uses global MT only to obtain one implicit ROR fixture seed', function (): void {
    mt_srand(712);
    $seed = mt_rand(0, 0x7fffffff);
    $next = mt_rand();
    mt_srand(712);
    $explicit = Outcome::of(fn () => Ror::fake(seed: $seed)->compact());
    $implicit = Outcome::of(fn () => Ror::fake()->compact());
    expect($implicit)->toBeString()->toBe($explicit)->and(mt_rand())->toBe($next);
});
