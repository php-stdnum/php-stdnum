<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\US\InvalidPassportException;
use Stdnum\US\Passport;
use Stdnum\US\PassportFormat;

it('keeps qualified US passport operations total while controlling disclosure', function (): void {
    $failure = null;
    try {
        // State Department SPECIMEN, FAM illustrative reference and PA I-9 example.
        foreach (['E00007734', '123456789', 'B9876543'] as $raw) {
            foreach ([new Passport($raw), Passport::parse($raw), Passport::tryParse($raw)] as $number) {
                expect($number)->toBeInstanceOf(Passport::class)->and($number->value())->toBe($raw)
                    ->and($number->compact())->toBe($raw)->and($number->format(PassportFormat::Raw))->toBe($raw)
                    ->and($number->format())->toBe($number->compact())
                    ->and($number->format(PassportFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
                    ->and((string) $number)->toBe($number->compact())
                    ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"');
            }
            expect(Passport::check($raw))->toBeNull()->and(Passport::isValid($raw))->toBeTrue();
        }
        foreach (['1234567' => GenericInvalidReason::InvalidLength, '12345678' => GenericInvalidReason::InvalidFormat,
            'a12345678' => GenericInvalidReason::InvalidFormat, 'A123456789' => GenericInvalidReason::InvalidLength] as $raw => $reason) {
            $raw = (string) $raw;
            expect(Passport::check($raw))->toBe($reason)->and(Passport::tryParse($raw))->toBeNull()
                ->and(Passport::isValid($raw))->toBeFalse();
            try {
                Passport::parse($raw);
                test()->fail('An unsupported passport representation must be rejected.');
            } catch (InvalidPassportException $exception) {
                expect($exception->reason)->toBe($reason)->and($exception->value)->toBe('[redacted]')
                    ->and($exception->getMessage())->not->toBeEmpty();
            }
        }
        expect(Passport::corroboration())->toBe([]);
        $rows = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR)['rows'];
        foreach ([$rows[0], $rows[31]] as $row) {
            expect(Passport::fake(seed: $row['seed'])->value())->toBe($row['value']);
        }
    } catch (Throwable $caught) {
        $failure = $caught;
    }
    expect($failure)->toBeNull();
});
