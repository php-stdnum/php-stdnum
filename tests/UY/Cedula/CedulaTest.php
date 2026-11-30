<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\UY\Cedula;

beforeEach(function (): void {
    expect(class_exists(Cedula::class))->toBeTrue();
});

it('applies the source-qualified Cedula grammar and typed rejections', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/uy-cedula.json');
    expect($rows)->toHaveCount(163);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Cedula::check($row['input']))->toBe($reason)
            ->and(Cedula::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Cedula::tryParse($row['input'])?->compact()))->toBe($row['valid'] ? str_replace(['.', '-'], '', $row['input']) : null);
    }
    expect(Cedula::check(str_repeat('0', 128)))->toBe(Reason::InvalidLength)
        ->and(Cedula::check(str_repeat('A', 129)))->toBe(InputRejection::TooLarge)
        ->and(Cedula::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Cedula::class, 'fake'))->toBeTrue();
});

it('masks Cedula and permits explicit canonical disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Cedula::class, '10000008', '1.000.000-8', '10000009', Reason::InvalidChecksum)))->toBeNull();
    $object = Cedula::parse('1.000.000-8');
    expect(array_values((array) $object))->toHaveCount(1)
        ->and(array_values((array) $object)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('registers the Cedula under its issuing country', function (): void {
    $type = (new ReflectionClass(Cedula::class))->getAttributes(\Stdnum\Attribute\NumberType::class)[0]->newInstance();
    expect($type->iso)->toBe(\Stdnum\Iso::UY);
});
