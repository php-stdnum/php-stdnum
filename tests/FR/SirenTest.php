<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\FR\InvalidSirenException;
use Stdnum\FR\Siren;
use Stdnum\FR\SirenFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

require_once __DIR__.'/SirenSiret/Assertions.php';

it('provides the immutable nine digit SIREN API with exact native presentation', function (): void {
    frenchEnterpriseRequire(Siren::class);
    $raw = '001234566'; // Independently constructed; no issued identity assertion.
    $number = new Siren($raw);
    expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)
        ->and($number->compact())->toBe($raw)->and((string) $number)->toBe($raw)
        ->and($number->jsonSerialize())->toBe($raw)->and(json_encode($number))->toBe('"'.$raw.'"')
        ->and($number->format())->toBe($raw)->and($number->format(SirenFormat::Raw))->toBe($raw)
        ->and($number->format(SirenFormat::Separated))->toBe('001 234 566')
        ->and($number->format(SirenFormat::Masked))->toBe('0*******6')
        ->and(Siren::parse($raw)->compact())->toBe($raw)->and(Siren::tryParse($raw)?->compact())->toBe($raw)
        ->and(Siren::isValid($raw))->toBeTrue()->and(Siren::check($raw))->toBeNull()
        ->and(Siren::corroboration())->toBe([Corroboration::Checksum]);
    $reflection = new ReflectionClass($number);
    expect($reflection->isReadOnly())->toBeTrue()->and($reflection->isFinal())->toBeTrue();
    foreach (['isIssued', 'isAssigned', 'isRegistered', 'isActive', 'legalForm', 'activity', 'issuedAt', 'vat', 'verify'] as $method) {
        expect(method_exists($number, $method))->toBeFalse();
    }
});

it('accepts independently formed SIRENs including significant and all zeros', function (): void {
    frenchEnterpriseRequire(Siren::class);
    foreach (frenchEnterpriseFixture()['siren_positives'] as $value) {
        expect(frenchEnterpriseLuhn($value) % 10)->toBe(0)
            ->and(Siren::check($value))->toBeNull()->and(Siren::parse($value)->compact())->toBe($value);
    }
    expect(Siren::parse('000000000')->compact())->toBe('000000000');
});

it('uses nine digit Luhn parity and every independently calculated decimal control', function (): void {
    frenchEnterpriseRequire(Siren::class);
    foreach (frenchEnterpriseFixture()['siren_controls'] as $digit => $value) {
        expect(substr($value, -1))->toBe((string) $digit)->and(Siren::check($value))->toBeNull();
        foreach (range(0, 9) as $wrong) {
            if ($wrong !== $digit) {
                expect(Siren::check(substr($value, 0, 8).$wrong))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
    // Fixed odd-left doubling incorrectly rejects this full-nine vector.
    expect(frenchEnterpriseLuhn('001234566'))->toBe(30)->and(Siren::isValid('001234566'))->toBeTrue();
});

it('normalizes only exact SIREN grouping and six bounded outer ASCII whitespace bytes', function (string $value): void {
    frenchEnterpriseRequire(Siren::class);
    expect(Siren::parse($value)->compact())->toBe('001234566');
})->with([
    'compact' => ['001234566'],
    'grouped' => ['001 234 566'],
    'outer ASCII six' => [" \t\r\n\v\f001 234 566\f\v\n\r\t "],
    'original128bytes' => [str_repeat(' ', 119).'001234566'],
]);

it('reports safe typed SIREN failures without retaining unbounded input', function (string $value, mixed $reason): void {
    frenchEnterpriseRequire(Siren::class);
    expect(Siren::check($value))->toBe($reason)->and(Siren::isValid($value))->toBeFalse()->and(Siren::tryParse($value))->toBeNull();
    foreach (['constructor', 'parse'] as $entry) {
        try {
            $entry === 'constructor' ? new Siren($value) : Siren::parse($value);
            test()->fail('Invalid SIREN must throw its typed reason.');
        } catch (InvalidSirenException $error) {
            expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($value))->and($error->getPrevious())->toBeNull();
            if (strlen($value) > 3) {
                expect($error->getMessage())->not->toContain($value);
            }
        }
    }
})->with([
    'empty' => ['', GenericInvalidReason::InvalidFormat],
    'blank' => [" \t\r\n\v\f", GenericInvalidReason::InvalidFormat],
    'one' => ['0', GenericInvalidReason::InvalidLength],
    'eight' => ['00123456', GenericInvalidReason::InvalidLength],
    'ten' => ['0012345660', GenericInvalidReason::InvalidLength],
    'wrong control' => ['001234567', GenericInvalidReason::InvalidChecksum],
    'spaced wrong control' => [' 001 234 567 ', GenericInvalidReason::InvalidChecksum],
    'no country prefix' => ['FR001234566', GenericInvalidReason::InvalidFormat],
    'hyphens' => ['001-234-566', GenericInvalidReason::InvalidFormat],
    'dots' => ['001.234.566', GenericInvalidReason::InvalidFormat],
    'double spaces' => ['001  234 566', GenericInvalidReason::InvalidFormat],
    'bad grouped width' => ['001 234 56', GenericInvalidReason::InvalidFormat],
    'internal tab' => ["001\t234\t566", GenericInvalidReason::InvalidFormat],
    'fullwidth' => ['00123456９', GenericInvalidReason::InvalidFormat],
    'NBSP' => ["\u{00A0}001234566", GenericInvalidReason::InvalidFormat],
    'NUL' => ["001234566\0", GenericInvalidReason::InvalidFormat],
    'original129bytes' => [str_repeat(' ', 120).'001234566', InputRejection::TooLarge],
    'bound before format' => [str_repeat('-', 129), InputRejection::TooLarge],
]);

it('constructs exact independently frozen SIRENs over 2000 seeds and signed extremes', function (): void {
    frenchEnterpriseFaker(Siren::class, 'siren');
});

it('preserves the SIREN Faker signature normalized seeds ignored clocks and exact global MT state', function (): void {
    frenchEnterpriseFakerContract(Siren::class, 'siren');
});

it('protects actual SIREN native and Faker wrong type argument traces', function (): void {
    frenchEnterpriseTraces(Siren::class, InvalidSirenException::class, '001234567');
});
