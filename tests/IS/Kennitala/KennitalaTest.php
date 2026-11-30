<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\IS\Kennitala;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Kennitala::class))->toBeTrue();
});

it('applies the source-qualified Kennitala grammar and typed rejections', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/is-kennitala.json');
    expect($rows)->toHaveCount(255);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Kennitala::check($row['input']))->toBe($reason)
            ->and(Kennitala::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Kennitala::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? str_replace(['.', '-'], '', $row['input']) : null);
    }
    expect(Kennitala::check(str_repeat('0', 128)))->toBe(Reason::InvalidLength)
        ->and(Kennitala::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Kennitala::corroboration())->toBe([])
        ->and(method_exists(Kennitala::class, 'fake'))->toBeTrue();
});

it('limits the enterprise checksum to the offset day field', function (): void {
    // Each synthetic value fails the weighted control. Only 41 through 71 select it.
    foreach (['40' => null, '41' => Reason::InvalidChecksum, '71' => Reason::InvalidChecksum, '72' => null] as $day => $reason) {
        expect(Kennitala::check($day.'00000000'))->toBe($reason);
    }
});

it('masks Kennitala and permits explicit canonical disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Kennitala::class, '0209804299', '020980-4299', '020980429X', Reason::InvalidFormat)))->toBeNull();
    $object = Kennitala::parse('020980-4299');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('selects only the six Registers Iceland fictional test records', function (): void {
    $examples = ['2811913049', '0209804299', '0404044400', '1005148220', '2412198560', '3003228340'];
    foreach ([7 => 0, 0 => 1, 8 => 0, 42 => 3, -1 => 5] as $seed => $index) {
        expect(Kennitala::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact())->toBe($examples[$index]);
    }
    foreach (range(0, 30) as $seed) {
        expect(Kennitala::fake(seed: $seed)->value())->toBeIn($examples);
    }
});

it('registers the Kennitala under its issuing country', function (): void {
    $type = (new ReflectionClass(Kennitala::class))->getAttributes(\Stdnum\Attribute\NumberType::class)[0]->newInstance();
    expect($type->iso)->toBe(\Stdnum\Iso::IS);
});
