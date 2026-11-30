<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

// Authority examples, synthetic lexical boundaries and generation subsets in the corresponding identifier profiles.
dataset('final African and island routing profiles', [
    'LR' => [Stdnum\LR\Postcode::class, Stdnum\LR\InvalidPostcodeException::class, '1000', '1000', ['4000', '0000'], ['1000 Monrovia 10'], [], ['1026', '1060', '1008', '1098', '1091', '1099']],
    'LS' => [Stdnum\LS\Postcode::class, Stdnum\LS\InvalidPostcodeException::class, '100', '100', ['400', '000', '999'], ['PO Box 500', 'LS100'], [], ['126', '160', '108', '198', '191', '199']],
    'SZ' => [Stdnum\SZ\Postcode::class, Stdnum\SZ\InvalidPostcodeException::class, 'H100', 'H100', ['M202', 'L300', 'S400', 'h000'], ['H 100', 'H1A0'], ['A100'], ['H106', 'H115', 'H102', 'H125', 'H123', 'H125']],
    'CV' => [Stdnum\CV\CodigoPostal::class, Stdnum\CV\InvalidCodigoPostalException::class, '1176001', '1176-001', ['7937-049', '9117-001', '1000-000', '9999999'], ['7600-00X', '117-6001'], ['0176-001'], ['1176266', '1176601', '1176088', '1176982', '1176918', '1176999']],
    'DJ' => [Stdnum\DJ\CodePostal::class, Stdnum\DJ\InvalidCodePostalException::class, '77101', '77101', ['77201', '77601', '77105', '77000'], ['77 1 01'], ['76101', '78101'], ['77102', '77104', '77101', '77105', '77105', '77105']],
    'TL' => [Stdnum\TL\CodigoPostal::class, Stdnum\TL\InvalidCodigoPostalException::class, 'TL10001', 'TL10001', ['TL11212', 'TL10901', 'TL42000', 'tl00000'], ['10001', 'TL 11212', 'TL-10001'], [], ['TL10026', 'TL10060', 'TL10008', 'TL10098', 'TL10091', 'TL10099']],
    'BM' => [Stdnum\BM\PostalCode::class, Stdnum\BM\InvalidPostalCodeException::class, 'FL02', 'FL 02', ['FL 07', 'HM HX', 'HM GX', 'hmhx', 'ZZ 00', 'zz ZZ'], ['HM H1', 'HM 1H', 'F L02', 'FL  02'], [], ['FL26', 'FL60', 'FL08', 'FL98', 'FL91', 'FL99']],
    'KY' => [Stdnum\KY\Postcode::class, Stdnum\KY\InvalidPostcodeException::class, 'KY11103', 'KY1-1103', ['KY1-1600', 'KY2-2000', 'KY3-2500', 'ky30000'], ['KY1 1103', 'KY-11103', 'KY1--1103'], ['KY0-1103', 'KY4-1103'], ['KY11126', 'KY11160', 'KY11108', 'KY11198', 'KY11191', 'KY11199']],
    'LC' => [Stdnum\LC\Postcode::class, Stdnum\LC\InvalidPostcodeException::class, 'LC04101', 'LC04 101', ['LC05 201', 'LC05  201', 'LC10 101', 'LC00 000'], ['LC04   101', 'LC 04101', 'LC04-101'], [], ['LC04126', 'LC04160', 'LC04108', 'LC04198', 'LC04191', 'LC04199']],
    'KN' => [Stdnum\KN\PostalCode::class, Stdnum\KN\InvalidPostalCodeException::class, 'KN0101', 'KN0101', ['KN0602', 'KN0902', 'KN0802', 'kn0000'], ['01 01', 'KN 0101', 'KN01 01'], [], ['KN0127', 'KN0160', 'KN0109', 'KN0198', 'KN0191', 'KN0199']],
    'VC' => [Stdnum\VC\Postcode::class, Stdnum\VC\InvalidPostcodeException::class, 'VC0120', 'VC0120', ['VC0100', 'VC0274', 'VC0400', 'vc0000'], ['VC 0120', '0120', 'VC-0400'], [], ['VC0126', 'VC0160', 'VC0108', 'VC0198', 'VC0191', 'VC0199']],
    'VG' => [Stdnum\VG\Postcode::class, Stdnum\VG\InvalidPostcodeException::class, 'VG1110', 'VG1110', ['VG1150', 'vg0000'], ['1110', 'VG 1110', 'VI1110'], [], ['VG1126', 'VG1160', 'VG1108', 'VG1198', 'VG1191', 'VG1199']],
    'MS' => [Stdnum\MS\Postcode::class, Stdnum\MS\InvalidPostcodeException::class, 'MSR1110', 'MSR1110', ['MSR1350', 'MSR1210', 'msr0000'], ['MS1110', 'MSR 1110', '1110'], [], ['MSR1126', 'MSR1160', 'MSR1108', 'MSR1198', 'MSR1191', 'MSR1199']],
    'KI' => [Stdnum\KI\Postcode::class, Stdnum\KI\InvalidPostcodeException::class, 'KI0107', 'KI0107', ['KI0102', 'KI0108', 'KI0201', 'KI0303', 'ki0000'], ['KI 0107', '0107', 'KI-0107'], [], ['KI0105', 'KI0111', 'KI0102', 'KI0118', 'KI0117', 'KI0118']],
    'WS' => [Stdnum\WS\Postcode::class, Stdnum\WS\InvalidPostcodeException::class, 'WS1190', 'WS1190', ['WS1251', 'WS1422', 'WS2590', 'ws0000'], ['96799', 'WS 1190', 'AS1190'], [], ['WS1126', 'WS1160', 'WS1108', 'WS1198', 'WS1191', 'WS1199']],
]);

it('reads the routing field and preserves its domestic printed and canonical forms', function (string $type, string $exception, string $raw, string $display, array $other): void {
    expect(class_exists($type))->toBeTrue();
    foreach ([$raw, $display, strtolower($display)] as $input) {
        $code = $type::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($display)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR)))->toBe($raw);
    }
    foreach ($other as $value) {
        expect($type::isValid($value))->toBeTrue();
    }
    $region = in_array($type, [Stdnum\SZ\Postcode::class, Stdnum\CV\CodigoPostal::class, Stdnum\KY\Postcode::class], true);
    expect($type::corroboration())->toBe($region ? [Corroboration::RegionTable] : []);
})->with('final African and island routing profiles');

it('rejects malformed routing fields and preserves typed failure reasons', function (string $type, string $exception, string $raw, string $display, array $other, array $format, array $components): void {
    expect(class_exists($type))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...$format, '', ' '.$raw, $raw."\n", '１２３４', $raw.'!']],
        [GenericInvalidReason::InvalidLength, [substr($raw, 0, -1), $raw.'0']],
        [GenericInvalidReason::InvalidComponent, $components],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $values]) {
        foreach ($values as $value) {
            expect($type::check($value))->toBe($reason)
                ->and($type::tryParse($value))->toBeNull();
            expect(fn () => new $type($value))->toThrow($exception);
        }
    }
})->with('final African and island routing profiles');

it('produces the independent signed and wrap-equivalent postal seed vectors', function (string $type, string $exception, string $raw, string $display, array $other, array $format, array $components, array $anchors): void {
    expect(class_exists($type))->toBeTrue();
    foreach (array_combine([0, 42, -42, 362, 27615, 45196], $anchors) as $seed => $expected) {
        expect($type::fake(seed: $seed)->value())->toBe($expected)
            ->and($type::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->value())->toBe($expected);
    }
})->with('final African and island routing profiles');
