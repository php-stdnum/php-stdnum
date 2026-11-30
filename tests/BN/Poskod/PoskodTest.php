<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BN\InvalidPoskodException;
use Stdnum\BN\Poskod;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the Brunei postcode field and its postal presentation', function (): void {
    expect(class_exists(Poskod::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Brunei postcode.
    foreach ([
        ['BT2328', 'BT2328', 'BT2328'],
        ['bt2328', 'BT2328', 'BT2328'],
        ['KA1131', 'KA1131', 'KA1131'],
        ['PA0001', 'PA0001', 'PA0001'],
        ['TA0000', 'TA0000', 'TA0000'],
    ] as [$input, $canonical, $formatted]) {
        $code = Poskod::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($formatted)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(Poskod::corroboration())->toBe([Corroboration::RegionTable]);
});

it('checks the Brunei postcode reason boundaries', function (): void {
    expect(class_exists(Poskod::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['BT232', 'BT23288']],
        [GenericInvalidReason::InvalidFormat, ['B12328', 'BT23A8', 'BT 2328']],
        [GenericInvalidReason::InvalidComponent, ['ZT2328']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "BT2328\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Poskod::check($input))->toBe($reason)
                ->and(Poskod::tryParse($input))->toBeNull();
            expect(fn () => Poskod::parse($input))->toThrow(InvalidPoskodException::class);
        }
    }
});

it('reproduces the independent Brunei postcode generation anchors', function (): void {
    expect(class_exists(Poskod::class))->toBeTrue();
    foreach ([0 => 'BR2626', 42 => 'BR6026', -42 => 'BR0826', 35 => 'BR0026', 43 => 'BR9926'] as $seed => $expected) {
        expect(Poskod::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Poskod::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Poskod::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
