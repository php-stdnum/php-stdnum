<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\IE\CroCompanyNumber;
use Stdnum\IE\CroCompanyNumberFormat;
use Stdnum\IE\InvalidCroCompanyNumberException;
use Stdnum\InputRejection;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified CroCompanyNumber representations and boundaries', function (): void {
    expect(class_exists(CroCompanyNumber::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ie-cro-company-number.json');
    expect($rows)->toHaveCount(27);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(CroCompanyNumber::check($row['input']))->toBe($reason)
            ->and(CroCompanyNumber::isValid($row['input']))->toBe($row['valid']);
    }
    expect(CroCompanyNumber::corroboration())->toBe([])
        ->and(is_subclass_of(CroCompanyNumber::class, Fakeable::class))->toBeTrue();
});

it('preserves the entire public company number and masks explicit presentation', function (): void {
    expect(class_exists(CroCompanyNumber::class))->toBeTrue();
    foreach ([new CroCompanyNumber('0000049'), CroCompanyNumber::parse('0000049'), CroCompanyNumber::tryParse('0000049')] as $number) {
        expect($number)->toBeInstanceOf(CroCompanyNumber::class)
            ->and($number->value())->toBe('0000049')
            ->and($number->compact())->toBe('0000049')
            ->and($number->format())->toBe('0000049')
            ->and($number->format(CroCompanyNumberFormat::Raw))->toBe('0000049')
            ->and($number->format(CroCompanyNumberFormat::Masked))->toBe('*******')
            ->and((string) $number)->toBe('0000049')
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"0000049"');
    }
    expect(CroCompanyNumber::tryParse('A07'))->toBeNull()
        ->and(CroCompanyNumber::check(str_repeat('1', 129)))->toBe(InputRejection::TooLarge);
    foreach ([['A07', GenericInvalidReason::InvalidFormat], ['00000001', GenericInvalidReason::InvalidLength]] as [$input, $reason]) {
        expect(fn () => CroCompanyNumber::parse($input))->toThrow(function (InvalidCroCompanyNumberException $error) use ($input, $reason): void {
            expect($error->reason)->toBe($reason)->and($error->value)->toBe($input)
                ->and($error->getMessage())->not->toBe('')->not->toContain($input);
        });
    }
});
