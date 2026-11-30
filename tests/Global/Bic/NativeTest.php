<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Bic;
use Stdnum\Global\BicFormat;
use Stdnum\Global\InvalidBicException;
use Stdnum\InputRejection;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Support\Redact;

/** Missing production code must fail an assertion before any native call. */
function requireBicType(): void
{
    expect(class_exists(Bic::class))->toBeTrue();
}

it('keeps the official fictional business-party example and exact native representations', function (): void {
    requireBicType();
    // ISO TC68, What is BIC?, 2020-08-31: MyBank SA is explicitly illustrative.
    // https://committee.iso.org/sites/tc68/home/articles/content-left-area/articles/what-is-bic.html
    $number = new Bic('ABCDBE22');
    expect($number->value())->toBe('ABCDBE22')->and($number->value)->toBe('ABCDBE22')
        ->and($number->compact())->toBe('ABCDBE22')->and((string) $number)->toBe('ABCDBE22')
        ->and($number->jsonSerialize())->toBe('ABCDBE22')->and(json_encode($number))->toBe('"ABCDBE22"')
        ->and($number->format())->toBe('ABCDBE22')->and($number->format(BicFormat::Raw))->toBe('ABCDBE22')
        ->and($number->format(BicFormat::Masked))->toBe('A******2')
        ->and(Bic::parse('ABCDBE22')->compact())->toBe('ABCDBE22')
        ->and(Bic::tryParse('ABCDBE22')?->compact())->toBe('ABCDBE22')
        ->and(Bic::isValid('ABCDBE22'))->toBeTrue()->and(Bic::check('ABCDBE22'))->toBeNull();
    $reflection = new ReflectionClass($number);
    expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue();
});

it('accepts the general ISO prefix suffix and branch alphabet without importing the FIN profile', function (string $raw): void {
    requireBicType();
    // All except the source illustration are independently constructed lexical
    // specimens. There is no claim of allocation, non-allocation or connectivity.
    expect(Bic::check($raw))->toBeNull()->and(Bic::parse($raw)->compact())->toBe($raw)
        ->and(Bic::parse($raw)->businessPartyIdentifier())->toBe(substr($raw, 0, 8))
        ->and(Bic::parse($raw)->countryCode())->toBe(substr($raw, 4, 2))
        ->and(Bic::parse($raw)->branchIdentifier())->toBe(strlen($raw) === 11 ? substr($raw, 8, 3) : null);
})->with([
    'official fictional BIC8' => ['ABCDBE22'],
    'all-numeric party prefix' => ['0000DE00'],
    'mixed prefix and ISO suffix zero I' => ['A0B1DE0I'],
    'numeric prefix and suffix one O' => ['0123US1O'],
    'suffix zero zero' => ['ABCDRO00'],
    'suffix zero one' => ['ABCDRO01'],
    'suffix zero two' => ['ABCDRO02'],
    'suffix I O' => ['ABCDROIO'],
    'optional numeric branch' => ['0000DE00000'],
    'optional mixed branch' => ['A0B1DE0I0Z9'],
    'explicit XXX branch' => ['ABCDBE22XXX'],
    'non-European country' => ['ABCDUSZZ'],
    'Japanese country' => ['ABCDJP01'],
    'Kosovo SWIFT exception' => ['ABCDXK00'],
]);

it('preserves BIC8 BIC11 and explicit XXX as distinct text without inferred branch equivalence', function (): void {
    requireBicType();
    foreach (['ABCDBE22' => null, 'ABCDBE22XXX' => 'XXX', 'ABCDBE22001' => '001'] as $raw => $branch) {
        $number = Bic::parse($raw);
        expect($number->compact())->toBe($raw)->and($number->businessPartyIdentifier())->toBe('ABCDBE22')
            ->and($number->branchIdentifier())->toBe($branch)
            ->and($number->format(BicFormat::Masked))->toBe(substr($raw, 0, 1).str_repeat('*', strlen($raw) - 2).substr($raw, -1));
    }
});

it('accepts every current ISO country plus the expressly retained former-code and Kosovo policies', function (): void {
    requireBicType();
    $current = array_values(array_filter(Iso::cases(), static fn (Iso $iso): bool => $iso->isOfficiallyAssigned()));
    expect($current)->toHaveCount(249);
    foreach ($current as $iso) {
        // Independent lexical constructions, never claims of registered BICs.
        $value = 'A0B1'.$iso->value.'00';
        expect(Bic::parse($value)->countryCode())->toBe($iso->value)
            ->and(Bic::parse($value.'000')->compact())->toBe($value.'000');
    }
    // DNB, Ländercodes nach DIN ISO 3166, 2020-01-28, p8, ISO 3166-3
    // column. The five reused codes AI/BQ/BY/GE/SK already occur above.
    // This union is deliberate broad structural library policy: the source
    // does not assert that every former country retains allocated BICs today.
    $former = ['AN', 'BU', 'CS', 'CT', 'DD', 'DY', 'FQ', 'FX', 'HV', 'JT', 'MI', 'NH', 'NQ', 'NT', 'PC', 'PU', 'PZ', 'RH', 'SU', 'TP', 'VD', 'WK', 'YD', 'YU', 'ZR'];
    expect($former)->toHaveCount(25)->and(array_unique($former))->toHaveCount(25);
    foreach ([...$former, 'XK'] as $country) {
        expect(Bic::parse('A0B1'.$country.'00')->countryCode())->toBe($country)
            ->and(Bic::parse('A0B1'.$country.'00000')->compact())->toBe('A0B1'.$country.'00000');
    }
});

it('folds ASCII lowercase and trims only bounded surrounding ASCII whitespace', function (string $input, string $canonical): void {
    requireBicType();
    expect(Bic::parse($input)->compact())->toBe($canonical);
})->with([
    'lowercase BIC8' => ['abcdbe22', 'ABCDBE22'],
    'lowercase BIC11' => ['a0b1de0i0z9', 'A0B1DE0I0Z9'],
    'six ASCII whitespace characters' => [" \t\r\n\v\fabcdbe22\f\v\n\r\t ", 'ABCDBE22'],
    'exact original input bound' => [str_repeat(' ', 120).'abcdbe22', 'ABCDBE22'],
]);

it('rejects malformed BIC input with a flat reason and no diagnostic disclosure', function (string $input, mixed $reason): void {
    requireBicType();
    expect(Bic::check($input))->toBe($reason)->and(Bic::isValid($input))->toBeFalse()
        ->and(Bic::tryParse($input))->toBeNull();
    foreach (['constructor', 'parse'] as $entry) {
        try {
            $entry === 'constructor' ? new Bic($input) : Bic::parse($input);
            test()->fail('Malformed BIC input must throw its typed exception.');
        } catch (InvalidBicException $error) {
            expect($error->reason)->toBe($reason)->and($error->value)->toBe(Redact::label($input))
                ->and($error->getPrevious())->toBeNull();
            if (strlen($input) > 3) {
                expect($error->getMessage())->not->toContain($input);
            }
        }
    }
})->with([
    'empty' => ['', GenericInvalidReason::InvalidFormat],
    'whitespace only' => [" \t\n\r\v\f", GenericInvalidReason::InvalidFormat],
    'length 7' => ['ABCDBE2', GenericInvalidReason::InvalidLength],
    'length 9' => ['ABCDBE222', GenericInvalidReason::InvalidLength],
    'length 10' => ['ABCDBE2222', GenericInvalidReason::InvalidLength],
    'length 12' => ['ABCDBE222222', GenericInvalidReason::InvalidLength],
    'punctuation' => ['ABCD-BE22', GenericInvalidReason::InvalidFormat],
    'internal space' => ['ABCD BE22', GenericInvalidReason::InvalidFormat],
    'internal tab' => ["ABCD\tBE22", GenericInvalidReason::InvalidFormat],
    'internal newline' => ["ABCD\nBE22", GenericInvalidReason::InvalidFormat],
    'NUL' => ["ABCDBE22\0", GenericInvalidReason::InvalidFormat],
    'non-ASCII whitespace' => ["\u{00A0}ABCDBE22", GenericInvalidReason::InvalidFormat],
    'non-ASCII digit' => ["ABCDDE2\u{FF12}", GenericInvalidReason::InvalidFormat],
    'non-ASCII letter' => ["ABC\u{00C4}DE22", GenericInvalidReason::InvalidFormat],
    'branch punctuation' => ['ABCDBE22AB-', GenericInvalidReason::InvalidFormat],
    'numeric country' => ['ABCD1222', GenericInvalidReason::InvalidComponent],
    'mixed country' => ['ABCD1E22', GenericInvalidReason::InvalidComponent],
    'unassigned ZZ' => ['ABCDZZ22', GenericInvalidReason::InvalidComponent],
    'unassigned XX' => ['ABCDXX22', GenericInvalidReason::InvalidComponent],
    'EU is no BIC country' => ['ABCDEU22', GenericInvalidReason::InvalidComponent],
    'original bound precedes trim' => [str_repeat(' ', 121).'ABCDBE22', InputRejection::TooLarge],
    'original bound precedes bad format' => [str_repeat('-', 129), InputRejection::TooLarge],
]);

it('has no checksum or connectivity corroboration and exposes only positional components', function (): void {
    requireBicType();
    expect(Bic::corroboration())->toBe([]);
    foreach (['getBank', 'bank', 'bankName', 'isBank', 'isConnected', 'isActive', 'isRegistered', 'getStatus', 'status', 'checksum'] as $method) {
        expect(method_exists(Bic::class, $method))->toBeFalse();
    }
});

it('retains exact selected objects and explicit masking at the generic boundary', function (): void {
    requireBicType();
    $number = new Bic('A0B1DE0I0Z9');
    $codec = new IdentifierCodec('global.bic');
    $presenter = new IdentifierPresenter();
    expect($codec->parse($number)::class)->toBe(Bic::class)
        ->and($codec->parse('a0b1de0i0z9')->compact())->toBe('A0B1DE0I0Z9')
        ->and($presenter->present($number, 'masked'))->toBe('A*********9')
        ->and($presenter->present($number, 'canonical'))->toBe('A0B1DE0I0Z9');
    try {
        $codec->parse(new Stdnum\GB\CompanyNumber('00000000'));
        test()->fail('A different registered object is never coerced into a selected BIC.');
    } catch (InputTypeException $error) {
        expect($error->reason)->toBe('wrong_identifier_type');
    }
});

it('protects actual BIC validation and typed argument trace frames', function (): void {
    requireBicType();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-bic-input-71480529';
    try {
        foreach ([false, true] as $wrongType) {
            try {
                Bic::parse($wrongType ? [$marker] : $marker);
                test()->fail('Invalid BIC argument must fail.');
            } catch (InvalidBicException|TypeError $error) {
                expect($error->getMessage())->not->toContain($marker);
                $seen = 0;
                foreach ($error->getTrace() as $frame) {
                    if (($frame['class'] ?? '') !== Bic::class) {
                        continue;
                    }
                    foreach ($frame['args'] ?? [] as $argument) {
                        expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                        $seen++;
                    }
                }
                expect($seen)->toBeGreaterThan(0);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
