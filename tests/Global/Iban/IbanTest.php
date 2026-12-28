<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Iban;
use Stdnum\Global\IbanFormat;
use Stdnum\Global\InvalidIbanException;
use Stdnum\InputRejection;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Registry\Registry;

/** Frozen primary-source fixtures, independent of the production country table. */
function ibanSourceFixture(string $name): array
{
    return json_decode(file_get_contents(__DIR__.'/'.$name), true, flags: JSON_THROW_ON_ERROR);
}

function ibanAvailable(): void
{
    // An absent native type fails an assertion before any static call. A missing
    // class/bootstrap error cannot serve as the source-first RED evidence.
    expect(class_exists(Iban::class))->toBeTrue();
}

function ibanProfiles(): array
{
    $rows = [];
    foreach (ibanSourceFixture('registry-103.json')['profiles'] as $profile) {
        $rows[$profile['country']] = [$profile];
    }

    return $rows;
}

function ibanVectors(): array
{
    $rows = [];
    foreach (ibanSourceFixture('vectors.generated.json')['rows'] as [$label, $input, $reason]) {
        $rows[$label] = [$input, $reason];
    }

    return $rows;
}

it('pins all 89 Release 103 jurisdictions independently of native registration', function (): void {
    $source = ibanSourceFixture('registry-103.json');
    expect($source['schema_version'])->toBe(1)
        ->and($source['source']['release'])->toBe(103)
        ->and($source['source']['published'])->toBe('2026-09-17')
        ->and($source['source']['pdf_sha256'])->toBe('4f352af630187cf9253619d8a46d37edc0e6cecddecfe5dcaa69ac52035f958a')
        ->and($source['source']['txt_sha256'])->toBe('ad13d9595a991790ad1a5a1363d574a43357c710e3bce2170f95c9bef8932df0')
        ->and($source['profiles'])->toHaveCount(89)
        ->and(array_column($source['profiles'], 'country'))->toBe(explode(' ', 'AD AE AL AT AZ BA BE BG BH BI BR BY CH CR CY CZ DE DJ DK DO EE EG ES FI FK FO FR GB GE GI GL GR GT HN HR HU IE IL IQ IS IT JO KW KZ LB LC LI LT LU LV LY MC MD ME MK MN MR MT MU NI NL NO OM PK PL PS PT QA RO RS RU SA SC SD SE SI SK SM SO ST SV TL TN TR UA VA VG XK YE'));
});

it('registers the immutable international IBAN native contract with safe components', function (): void {
    ibanAvailable();
    $reflection = new ReflectionClass(Iban::class);
    expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $interface) {
        expect($reflection->implementsInterface($interface))->toBeTrue();
    }
    expect(Registry::resolve('global.iban')['class'])->toBe(Iban::class);
    $value = new Iban('DE07401814727825685140');
    expect($value->countryCode())->toBe('DE')->and($value->bban())->toBe('401814727825685140');
    foreach (['bankName', 'getBank', 'bic', 'accountExists', 'isActive', 'isSepaReachable', 'isConnected', 'owner'] as $method) {
        expect(method_exists(Iban::class, $method))->toBeFalse();
    }
});

it('accepts and presents each independently constructed profile control with every significant character', function (array $profile): void {
    ibanAvailable();
    $raw = $profile['synthetic'];
    $print = implode(' ', str_split($raw, 4));
    $trailing = in_array($profile['country'], ['BR', 'IS', 'MU', 'SC'], true) ? '****' : substr($raw, -4);
    $mask = $profile['country'].str_repeat('*', strlen($raw) - 6).$trailing;
    foreach ([$raw, $print, strtolower($raw), strtolower($print), " \t\n\r\v\f".$print."\f\v\r\n\t "] as $input) {
        $value = new Iban($input);
        expect(Iban::check($input))->toBeNull()->and(Iban::isValid($input))->toBeTrue()
            ->and(Iban::tryParse($input))->toBeInstanceOf(Iban::class)
            ->and(Iban::parse($input)->compact())->toBe($raw)
            ->and($value->value())->toBe($raw)->and($value->compact())->toBe($raw)
            ->and($value->countryCode())->toBe($profile['country'])->and($value->bban())->toBe(substr($raw, 4))
            ->and($value->format())->toBe($raw)->and($value->format(IbanFormat::Raw))->toBe($raw)
            ->and($value->format(IbanFormat::Separated))->toBe($print)
            ->and($value->format(IbanFormat::Masked))->toBe($mask)
            ->and($value->jsonSerialize())->toBe($raw)->and(json_encode($value))->toBe(json_encode($raw))
            ->and((string) $value)->toBe($raw);
    }
})->with(ibanProfiles());

it('shows only the country of an account whose number can contain a personal number', function (string $value): void {
    expect(Iban::parse($value)->format(IbanFormat::Masked))->toBe(substr($value, 0, 2).str_repeat('*', strlen($value) - 2));
})->with([
    'Nordea personal account' => ['SE4330000000001201029277'],
    'Polish tax account' => ['PL61101000712221890304346340'],
    'Polish social insurance account' => ['PL03600000020260002234567895'],
]);

it('shows the last four characters of an account that only resembles one of these', function (string $value): void {
    expect(Iban::parse($value)->format(IbanFormat::Masked))->toBe(substr($value, 0, 2).str_repeat('*', strlen($value) - 6).'1234');
})->with([
    'Nordea account with a clearing number' => ['SE1930000000011000001234'],
    'other account at the National Bank of Poland' => ['PL38101000712230000000001234'],
    'account of another Polish institution' => ['PL76600000020270000000001234'],
]);

it('matches source-first checksum length country-pattern and construction-independent seam vectors', function (string $input, ?string $reason): void {
    ibanAvailable();
    $expected = $reason === null ? null : GenericInvalidReason::from($reason);
    expect(Iban::check($input))->toBe($expected)
        ->and(Iban::isValid($input))->toBe($reason === null);
    if ($reason === null) {
        expect(Iban::parse($input)->compact())->toBe($input)->and(Iban::tryParse($input))->toBeInstanceOf(Iban::class);
    } else {
        expect(Iban::tryParse($input))->toBeNull();
        try {
            Iban::parse($input);
            test()->fail('The independent malformed-IBAN vector must throw.');
        } catch (InvalidIbanException $error) {
            expect($error->reason)->toBe($expected)->and($error->value)->toBe($input)
                ->and($error->getMessage())->not->toContain($input);
        }
    }
})->with(ibanVectors());

it('protects the original input bound before normalization and keeps typed error precedence', function (): void {
    ibanAvailable();
    $raw = 'DE07401814727825685140';
    expect(Iban::check(str_repeat(' ', 106).$raw))->toBeNull();
    foreach ([str_repeat(' ', 107).$raw, str_repeat('A', 129), str_repeat(' ', 129)] as $input) {
        expect(Iban::check($input))->toBe(InputRejection::TooLarge);
        try {
            new Iban($input);
            test()->fail('Original IBAN byte-size protection must reject before trimming.');
        } catch (InvalidIbanException $error) {
            expect($error->reason)->toBe(InputRejection::TooLarge)->and(strlen($error->value))->toBeLessThanOrEqual(128)
                ->and($error->getMessage())->not->toContain($input);
        }
    }
    foreach (['', '  ', 'DE', 'DEAA401814727825685140', 'D107401814727825685140', 'DE0740181472782568514!', 'DE07-4018-1472-7825-6851-40', 'DE07  4018 1472 7825 6851 40', 'DE074018 14727825685140', "DE07\t401814727825685140", "DE07\n401814727825685140", "\0".$raw, $raw."\0", "\u{00A0}".$raw, "\u{2003}".$raw, 'ＤＥ07401814727825685140', 'DE０７401814727825685140', 'DE07۴01814727825685140', 'DE07/401814727825685140'] as $input) {
        expect(Iban::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['ZZ89401814727825685140', 'US89401814727825685140', 'EU89401814727825685140', 'GF89401814727825685140', 'AX89401814727825685140'] as $input) {
        expect(Iban::check($input))->toBe(GenericInvalidReason::InvalidComponent);
    }
    expect(Iban::check('DE07'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Iban::check('DE0740181472782568514'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Iban::check('DE07A01814727825685140'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Iban::check('DE06401814727825685140'))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('preserves canonical presentation and explicitly selected masking', function (): void {
    ibanAvailable();
    $raw = 'DE07401814727825685140';
    $value = new Iban($raw);
    $codec = new IdentifierCodec('global.iban');
    $presenter = new IdentifierPresenter();
    expect($codec->parse($value)->compact())->toBe($raw)
        ->and($codec->parse('de07 4018 1472 7825 6851 40')->compact())->toBe($raw)
        ->and($presenter->present($value, 'canonical'))->toBe($raw)
        ->and($presenter->present($value))->toBe($raw)
        ->and($presenter->present($value, 'masked'))->toBe('DE'.str_repeat('*', 16).'5140');
    try {
        $codec->parse(new Stdnum\CA\BusinessNumber('123456789'));
        test()->fail('A country VAT object cannot become an IBAN.');
    } catch (InputTypeException $error) {
        expect($error->reason)->toBe('wrong_identifier_type');
    }
});

it('retains original input in bounded exceptions while every native argument trace is sensitive', function (): void {
    ibanAvailable();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $input = 'de06 4018 1472 7825 6851 40';
    try {
        foreach (['__construct', 'parse'] as $method) {
            try {
                if ($method === '__construct') {
                    new Iban($input);
                } else {
                    Iban::parse($input);
                }
                test()->fail('A wrong IBAN checksum must throw.');
            } catch (InvalidIbanException $error) {
                expect($error->value)->toBe($input)->and($error->reason)->toBe(GenericInvalidReason::InvalidChecksum)
                    ->and($error->getMessage())->not->toContain('4018')->not->toContain($input)
                    ->and($error->getPrevious())->toBeNull();
                foreach ($error->getTrace() as $frame) {
                    if (str_starts_with($frame['class'] ?? '', 'Stdnum\\')) {
                        foreach ($frame['args'] ?? [] as $argument) {
                            if (is_string($argument)) {
                                expect($argument)->not->toContain('4018')->not->toContain('7825');
                            }
                        }
                    }
                }
            }
        }
        foreach (['parse', 'tryParse', 'isValid', 'check'] as $method) {
            try {
                Iban::$method([$input]);
                test()->fail('Wrong native IBAN argument types must throw.');
            } catch (TypeError $error) {
                expect($error->getMessage())->not->toContain($input);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Iban::class && ($frame['function'] ?? '') === $method));
                expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
