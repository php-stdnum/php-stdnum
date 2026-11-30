<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\TH\Pin;

beforeEach(function (): void {
    expect(class_exists(Pin::class))->toBeTrue();
});

it('reads the Thai civil register spellings and preserves every digit', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/th-pin.json');
    expect($rows)->toHaveCount(17);
    foreach ($rows as $row) {
        expect(Pin::isValid($row['input']))->toBe($row['valid'])
            ->and(Pin::check($row['input'])?->value)->toBe($row['reason']);
        if ($row['valid']) {
            expect(Outcome::of(fn () => Pin::parse($row['input'])->compact()))->toBe(str_replace(['-', ' '], '', $row['input']));
        }
    }
    expect(Pin::corroboration())->toBe([])
        ->and(method_exists(Pin::class, 'fake'))->toBeTrue();
});

it('protects Thai civil numbers and rejects malformed and oversized input', function (): void {
    expect(Pin::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Pin::check(str_repeat('!', 129)))->toBe(InputRejection::TooLarge);
    Disclosure::verify(Pin::class, '1100101245299', '1 1001 01245 29 9', '1 1001 01245 29 !', GenericInvalidReason::InvalidFormat);
    expect(array_values((array) Pin::parse('1100101245299')))->toHaveCount(1)
        ->and(array_values((array) Pin::parse('1100101245299'))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
