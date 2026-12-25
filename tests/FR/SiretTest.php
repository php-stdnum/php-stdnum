<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\FR\InvalidSiretException;
use Stdnum\FR\Siren;
use Stdnum\FR\Siret;
use Stdnum\FR\SiretFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Support\Redact;

require_once __DIR__.'/SirenSiret/Assertions.php';

it('provides the immutable fourteen digit SIRET API and preserves SIREN plus NIC width', function (): void {
    frenchEnterpriseRequire(Siret::class);
    $raw = '00123456600014'; // Independently constructed; not an issued establishment claim.
    $number = new Siret($raw);
    expect($number->value)->toBe($raw)->and($number->value())->toBe($raw)
        ->and($number->compact())->toBe($raw)->and((string) $number)->toBe($raw)
        ->and($number->jsonSerialize())->toBe($raw)->and(json_encode($number))->toBe('"'.$raw.'"')
        ->and($number->siren)->toBe('001234566')->and($number->nic)->toBe('00014')
        ->and($number->format())->toBe($raw)->and($number->format(SiretFormat::Raw))->toBe($raw)
        ->and($number->format(SiretFormat::Separated))->toBe('001 234 566 00014')
        ->and($number->format(SiretFormat::Masked))->toBe('0************4')
        ->and(Siret::parse($raw)->compact())->toBe($raw)->and(Siret::tryParse($raw)?->compact())->toBe($raw)
        ->and(Siret::isValid($raw))->toBeTrue()->and(Siret::check($raw))->toBeNull()
        ->and(Siret::corroboration())->toBe([Corroboration::Checksum]);
    $reflection = new ReflectionClass($number);
    expect($reflection->isReadOnly())->toBeTrue()->and($reflection->isFinal())->toBeTrue();
    foreach (['isIssued', 'isAssigned', 'isRegistered', 'isActive', 'legalForm', 'activity', 'issuedAt', 'geography', 'vat', 'verify'] as $method) {
        expect(method_exists($number, $method))->toBeFalse();
    }
});

it('checks independently formed complete SIRETs with significant and all zeros', function (): void {
    frenchEnterpriseRequire(Siret::class);
    foreach (frenchEnterpriseFixture()['siret_ordinary_positives'] as $value) {
        expect(frenchEnterpriseLuhn($value) % 10)->toBe(0)->and(frenchEnterpriseLuhn(substr($value, 0, 9)) % 10)->toBe(0)
            ->and(Siret::check($value))->toBeNull()->and(Siret::parse($value)->compact())->toBe($value);
    }
    expect(Siret::parse('00000000000000')->compact())->toBe('00000000000000');
});

it('uses complete fourteen digit Luhn parity and each independently calculated control', function (): void {
    frenchEnterpriseRequire(Siret::class);
    foreach (frenchEnterpriseFixture()['siret_controls'] as $digit => $value) {
        expect(substr($value, -1))->toBe((string) $digit)->and(Siret::check($value))->toBeNull();
        foreach (range(0, 9) as $wrong) {
            if ($wrong !== $digit) {
                expect(Siret::check(substr($value, 0, 13).$wrong))->toBe(GenericInvalidReason::InvalidChecksum);
            }
        }
    }
    expect(frenchEnterpriseLuhn('00123456600014'))->toBe(30)->and(Siret::isValid('00123456600014'))->toBeTrue();
});

it('checks the embedded SIREN independently of an otherwise correct complete SIRET control', function (): void {
    frenchEnterpriseRequire(Siret::class);
    foreach (frenchEnterpriseFixture()['invalid_embedded_siren'] as $value) {
        expect(frenchEnterpriseLuhn($value) % 10)->toBe(0)->and(frenchEnterpriseLuhn(substr($value, 0, 9)) % 10)->not->toBe(0)
            ->and(Siret::check($value))->toBe(GenericInvalidReason::InvalidComponent);
    }
});

it('does not invent an independent standalone NIC Luhn requirement', function (): void {
    frenchEnterpriseRequire(Siret::class);
    $value = frenchEnterpriseFixture()['independent_nic_counterexample'];
    expect($value)->toBe('00123456600014')->and(frenchEnterpriseLuhn(substr($value, 9)))->toBe(6)
        ->and(Siret::check($value))->toBeNull()->and(Siret::parse($value)->nic)->toBe('00014');
});

it('accepts only qualified La Poste alternate controls in their exact SIREN scope', function (): void {
    frenchEnterpriseRequire(Siret::class);
    $data = frenchEnterpriseFixture();
    foreach ($data['la_poste_constructed_cases'] as $row) {
        expect(Siret::check($row['value']))->toBe($row['valid'] ? null : GenericInvalidReason::InvalidChecksum);
    }
    foreach ($data['modulo5_outside_la_poste'] as $value) {
        expect(Siret::check($value))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('accepts exactly the La Poste establishments with a Luhn control or a digit sum divisible by five', function (): void {
    frenchEnterpriseRequire(Siret::class);
    $accepted = 0;
    $wrong = [];
    for ($nic = 0; $nic < 100_000; $nic++) {
        $value = '356000000'.sprintf('%05d', $nic);
        $expected = frenchEnterpriseLuhn($value) % 10 === 0 || array_sum(str_split($value)) % 5 === 0;
        $accepted += (int) $expected;
        if (Siret::isValid($value) !== $expected) {
            $wrong[] = $value;
        }
    }
    // 10,000 pass the Luhn control, 20,000 have the digit sum and 2,000 meet both rules.
    expect(array_slice($wrong, 0, 5))->toBe([])->and($accepted)->toBe(28_000);
});

it('normalizes only exact SIRET grouping and bounded six outer ASCII whitespace bytes', function (string $value): void {
    frenchEnterpriseRequire(Siret::class);
    expect(Siret::parse($value)->compact())->toBe('00123456600014');
})->with([
    'compact' => ['00123456600014'],
    'grouped' => ['001 234 566 00014'],
    'outer ASCII six' => [" \t\r\n\v\f001 234 566 00014\f\v\n\r\t "],
    'original128bytes' => [str_repeat(' ', 114).'00123456600014'],
]);

it('reports safe typed SIRET failures with bounded original input', function (string $value, mixed $reason): void {
    frenchEnterpriseRequire(Siret::class);
    expect(Siret::check($value))->toBe($reason)->and(Siret::isValid($value))->toBeFalse()->and(Siret::tryParse($value))->toBeNull();
    foreach (['constructor', 'parse'] as $entry) {
        try {
            $entry === 'constructor' ? new Siret($value) : Siret::parse($value);
            test()->fail('Invalid SIRET must throw its typed reason.');
        } catch (InvalidSiretException $error) {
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
    'thirteen' => ['0012345660001', GenericInvalidReason::InvalidLength],
    'fifteen' => ['001234566000140', GenericInvalidReason::InvalidLength],
    'wrong control' => ['00123456600015', GenericInvalidReason::InvalidChecksum],
    'grouped wrong control' => [' 001 234 566 00015 ', GenericInvalidReason::InvalidChecksum],
    'country prefix' => ['FR00123456600014', GenericInvalidReason::InvalidFormat],
    'punctuation' => ['001.234.566.00014', GenericInvalidReason::InvalidFormat],
    'NIC grouping' => ['001 234 566 000 14', GenericInvalidReason::InvalidFormat],
    'double space' => ['001 234 566  00014', GenericInvalidReason::InvalidFormat],
    'bad grouped width' => ['001 234 566 0014', GenericInvalidReason::InvalidFormat],
    'internal tab' => ["001\t234\t566\t00014", GenericInvalidReason::InvalidFormat],
    'fullwidth digit' => ['0012345660001４', GenericInvalidReason::InvalidFormat],
    'NBSP' => ["\u{00A0}00123456600014", GenericInvalidReason::InvalidFormat],
    'NUL' => ["00123456600014\0", GenericInvalidReason::InvalidFormat],
    'original129bytes' => [str_repeat(' ', 115).'00123456600014', InputRejection::TooLarge],
    'bound before format' => [str_repeat('-', 129), InputRejection::TooLarge],
]);

it('constructs exact independently frozen ordinary SIRETs over 2000 seeds and signed extremes', function (): void {
    frenchEnterpriseFaker(Siret::class, 'siret');
});

it('generates both ends of each range and never a La Poste establishment', function (int $seed, string $siren, string $siret): void {
    expect(Siren::fake(seed: $seed)->compact())->toBe($siren)
        ->and(Siret::fake(seed: $seed)->compact())->toBe($siret);
})->with([
    // SirenSiret/find-witnesses.mjs finds these rare seeds without calling the library.
    'lowest SIREN' => [52932901, '100000009', '10000000961613'],
    'highest SIREN' => [52078625, '999999998', '99999999841070'],
    'lowest sequence' => [4771, '888291481', '88829148100008'],
    'highest sequence' => [27233, '245829536', '24582953699997'],
    'La Poste is replaced' => [436763587, '356000000', '35600001850896'],
]);

it('preserves the single stream SIRET Faker signature ignored clocks and exact global MT state', function (): void {
    frenchEnterpriseFakerContract(Siret::class, 'siret');
});

it('protects actual SIRET native and Faker wrong type argument traces', function (): void {
    frenchEnterpriseTraces(Siret::class, InvalidSiretException::class, '00123456600015');
});
