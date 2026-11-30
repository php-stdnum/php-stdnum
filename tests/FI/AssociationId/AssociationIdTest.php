<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FI\AssociationId;
use Stdnum\FI\AssociationIdFormat;
use Stdnum\FI\InvalidAssociationIdException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the authority-derived AssociationId corpus through each entry point', function (): void {
    expect(class_exists(AssociationId::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/fi-associationid.json');
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => AssociationId::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => AssociationId::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => AssociationId::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(AssociationId::corroboration())->toBe([]);
});

it('preserves the public AssociationId canonical and presentation surfaces', function (): void {
    expect(class_exists(AssociationId::class))->toBeTrue();
    foreach ([['1', '1'], ['123.456', '123456'], ['00.075', '75'], ['000001', '1'], ['1.000', '1000']] as [$input, $expected]) {
        $number = AssociationId::parse($input);
        expect($number->value)->toBe($expected)->and($number->value())->toBe($expected)
            ->and($number->compact())->toBe($expected)->and($number->format())->toBe($expected)
            ->and($number->format(AssociationIdFormat::Raw))->toBe($expected)
            ->and($number->format(AssociationIdFormat::Masked))->toBe(str_repeat('*', strlen($expected)))
            ->and((string) $number)->toBe($expected)->and($number->jsonSerialize())->toBe($expected)
            ->and(json_decode(json_encode($number, JSON_THROW_ON_ERROR), true))->toBe($expected);
    }
    foreach (['!' => GenericInvalidReason::InvalidFormat, '1234567' => GenericInvalidReason::InvalidLength,
        '000000' => GenericInvalidReason::InvalidComponent, str_repeat('9', 129) => InputRejection::TooLarge] as $input => $reason) {
        $input = (string) $input;
        expect(AssociationId::check($input))->toBe($reason)->and(AssociationId::tryParse($input))->toBeNull()
            ->and(AssociationId::isValid($input))->toBeFalse();
        try {
            new AssociationId($input);
            test()->fail('Invalid AssociationId accepted.');
        } catch (InvalidAssociationIdException $error) {
            expect($error->reason)->toBe($reason)->and($error->getMessage())->not->toBe('')->not->toContain($input);
            if (strlen($input) <= 128) {
                expect($error->value)->toBe($input);
            }
        }
    }
});

it('prints the municipal thousands grouping for historical association numbers', function (): void {
    expect(class_exists(AssociationId::class))->toBeTrue();
    foreach (['1', '123', '1.456', '12.456', '123.456'] as $text) {
        expect(AssociationId::parse($text)->format(AssociationIdFormat::Grouped))->toBe($text);
    }
});
