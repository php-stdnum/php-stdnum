<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\CasRn;
use Stdnum\Global\CasRnFormat;
use Stdnum\Global\InvalidCasRnException;
use Stdnum\InputRejection;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the CasRn boundaries against independent authority vectors', function (): void {
    expect(class_exists(CasRn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-cas-rn.json');
    expect($rows)->toHaveCount(126);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(CasRn::check($row['input']))->toBe($reason)
            ->and(CasRn::isValid($row['input']))->toBe($row['valid']);
    }
    expect(CasRn::corroboration())->toBe([Corroboration::Checksum]);
});

it('presents the authority grouping and masks it on request', function (): void {
    expect(class_exists(CasRn::class))->toBeTrue();
    foreach (['9876543-21-5', '9876543215'] as $input) {
        foreach ([new CasRn($input), CasRn::parse($input), CasRn::tryParse($input)] as $number) {
            expect($number)->toBeInstanceOf(CasRn::class)
                ->and($number->value())->toBe('9876543-21-5')
                ->and($number->compact())->toBe('9876543-21-5')
                ->and($number->format())->toBe('9876543-21-5')
                ->and($number->format(CasRnFormat::Raw))->toBe('9876543-21-5')
                ->and($number->format(CasRnFormat::Masked))->toBe('************')
                ->and((string) $number)->toBe('9876543-21-5')
                ->and(json_encode($number))->toBe('"9876543-21-5"');
        }
    }
    expect(CasRn::parse('01003')->compact())->toBe('01-00-3')
        ->and(CasRn::tryParse('9876543-21-6'))->toBeNull()
        ->and(CasRn::check(str_repeat('1', 129)))->toBe(InputRejection::TooLarge)
        ->and(method_exists(CasRn::class, 'fake'))->toBeFalse();
});

it('reports the public CAS input exactly as supplied in typed failures', function (): void {
    expect(class_exists(CasRn::class))->toBeTrue();
    foreach (['9876543216' => GenericInvalidReason::InvalidChecksum, '9876543-21-6' => GenericInvalidReason::InvalidChecksum,
        '123' => GenericInvalidReason::InvalidLength, '9-8-6' => GenericInvalidReason::InvalidFormat] as $value => $reason) {
        $input = (string) $value;
        expect(fn () => CasRn::parse($input))->toThrow(function (InvalidCasRnException $failure) use ($input, $reason): void {
            expect($failure->reason)->toBe($reason)->and($failure->value)->toBe($input)
                ->and($failure->getMessage())->not->toBe('')->not->toContain($input);
        });
    }
});
