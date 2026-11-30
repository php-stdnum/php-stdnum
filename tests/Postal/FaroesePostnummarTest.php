<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FO\InvalidPostnummarException;
use Stdnum\FO\Postnummar;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the domestic and inbound forms of a Faroese postal code', function (): void {
    // Posta's Postal Code column and the UPU Faroe Islands sheet (Faroese postnummar).
    expect(class_exists(Postnummar::class))->toBeTrue();
    foreach (['100', '240', '270', '380', '388', '600', '700', '765', '766', '800'] as $issued) {
        foreach ([$issued, 'FO-'.$issued, 'fo-'.$issued] as $input) {
            $code = Postnummar::parse($input);
            expect($code->value())->toBe($issued)
                ->and($code->value)->toBe($issued)
                ->and($code->compact())->toBe($issued)
                ->and($code->format())->toBe($issued)
                ->and($code->format(PostalFormat::Separated))->toBe('FO-'.$issued)
                ->and($code->format(PostalFormat::Masked))->toBe('***')
                ->and((string) $code)->toBe($issued)
                ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR)))->toBe($issued)
                ->and(Postnummar::check($input))->toBeNull();
        }
    }
    expect(Postnummar::parse('FO-001')->compact())->toBe('001')
        ->and(Postnummar::isValid('000'))->toBeTrue()
        ->and(Postnummar::isValid('999'))->toBeTrue()
        ->and(Postnummar::corroboration())->toBe([]);
});

it('retains the caller input and a typed reason on malformed Faroese postcodes', function (): void {
    expect(class_exists(Postnummar::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['', 'FO-', 'FO100', 'FO 100', 'FO--100', 'DK-100', '1 00', 'FO-10A', "100\n", '１２３']],
        [GenericInvalidReason::InvalidLength, ['10', 'FO-10', '3800', 'FO-1000']],
        [InputRejection::TooLarge, [str_repeat('1', 129), 'FO-'.str_repeat('1', 126)]],
    ];
    foreach ($groups as [$reason, $values]) {
        foreach ($values as $input) {
            expect(Postnummar::check($input))->toBe($reason)
                ->and(Postnummar::tryParse($input))->toBeNull()
                ->and(Postnummar::isValid($input))->toBeFalse();
            expect(fn () => new Postnummar($input))->toThrow(InvalidPostnummarException::class);
        }
    }
    try {
        new Postnummar('FO-12');
    } catch (InvalidPostnummarException $exception) {
        expect($exception->value)->toBe('FO-12');
    }
});

it('generates three Faroese digits using independent signed-seed and endpoint vectors', function (): void {
    expect(class_exists(Postnummar::class))->toBeTrue();
    // Independent JavaScript mulberry32 calculation, one inclusive draw in 100..999.
    foreach ([0 => '339', 42 => '640', -42 => '179', 362 => '984', 27615 => '926', 45196 => '999', 1216 => '100'] as $seed => $expected) {
        $code = Postnummar::fake(seed: $seed);
        expect($code->value())->toBe($expected)
            ->and(Postnummar::parse($code->format(PostalFormat::Separated))->value())->toBe($expected)
            ->and(Postnummar::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->value())->toBe($expected);
    }
});
