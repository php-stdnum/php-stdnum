<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CH\Vat;

use Stdnum\GenericInvalidReason;

/**
 * Frozen before the VAT validator. ESTV supplies the marked compact, dotted and
 * spaced layouts; numeric specimens are independently constructed from Swiss enterprise UID structural validation and generation's
 * historical eCH scalar products, never from a VAT implementation or register.
 * The official layout illustration ends 789 and is not a checksum-valid anchor.
 */
final class TestVectors
{
    public const ARITHMETIC = [
        ['12345678', 168, 3, 8],
        ['99999999', 324, 5, 6],
        ['10000000', 5, 5, 6],
        ['10000007', 33, 0, 0],
        ['10000022', 23, 1, null],
        ['00000000', 0, 0, 0],
        ['00000001', 4, 4, 7],
        ['00000003', 12, 1, null],
        ['09999999', 279, 4, 7],
    ];

    public const VALID = [
        'compact-german' => ['CHE123456788MWST', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'compact-french' => ['CHE123456788TVA', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'compact-italian' => ['CHE123456788IVA', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'dotted-german' => ['CHE-123.456.788 MWST', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'dotted-french' => ['CHE-123.456.788 TVA', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'dotted-italian' => ['CHE-123.456.788 IVA', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'official-spaced-german' => ['CHE 123 456 788 MWST', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'official-spaced-french' => ['CHE 123 456 788 TVA', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'official-spaced-italian' => ['CHE 123 456 788 IVA', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'compact-marker-space' => ['CHE123456788 MWST', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'dotted-marker-adjacent' => ['CHE-123.456.788MWST', 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'intact-case-tolerance' => ["\t\n cHe-123.456.788 tVa\r\v\f", 'CHE123456788MWST', 'CHE-123.456.788 MWST', 'CHE1*******8MWST'],
        'all-nines' => ['CHE999999996MWST', 'CHE999999996MWST', 'CHE-999.999.996 MWST', 'CHE9*******6MWST'],
        'zero-control' => ['CHE100000070MWST', 'CHE100000070MWST', 'CHE-100.000.070 MWST', 'CHE1*******0MWST'],
        'all-zero-structural-policy' => ['CHE000000000MWST', 'CHE000000000MWST', 'CHE-000.000.000 MWST', 'CHE0*******0MWST'],
        'leading-zero-structural-policy' => ['CHE000000017MWST', 'CHE000000017MWST', 'CHE-000.000.017 MWST', 'CHE0*******7MWST'],
        'leading-zero-french' => ['CHE-000.000.017 TVA', 'CHE000000017MWST', 'CHE-000.000.017 MWST', 'CHE0*******7MWST'],
        'leading-zero-spaced-italian' => ['CHE 099 999 997 IVA', 'CHE099999997MWST', 'CHE-099.999.997 MWST', 'CHE0*******7MWST'],
    ];

    public const INVALID_FORMAT = [
        '', ' ', 'CHE123456788', 'CHE-123.456.788', '123456788', '123456788MWST',
        'MWST-Nummer: CHE-123.456.788', 'MWST-Nummer: CHE123456788',
        'CHE123456788VAT', 'CHE-123.456.788 VAT', 'CHE123456788vat',
        'CHE123456788MWSTMWST', 'CHE123456788MWSTTVA', 'CHE123456788TVA IVA',
        'CHE123456788MWST (VAT)', 'MWSTCHE123456788', 'CH123456788MWST',
        'DE123456788MWST', 'ADM123456788MWST', 'C HE123456788MWST',
        'CHE123456788M WST', 'CHE123456788T VA', 'CHE123456788I VA',
        'CHE123.456.788MWST', 'CHE-123456788MWST', 'CHE-123-456-788 MWST',
        'CHE-123,456,788 MWST', 'CHE/123/456/788MWST', 'CHE--123.456.788 MWST',
        'CHE-123..456.788 MWST', 'CHE-12.3456.788 MWST', 'CHE-1234.56.788 TVA',
        'CHE-123.4567.88 IVA', 'CHE 12 3456 788 MWST', 'CHE 1234 56 788 TVA',
        'CHE 123 4567 88 IVA', 'CHE  123 456 788 MWST', 'CHE 123  456 788 MWST',
        'CHE 123456788 MWST', 'CHE123456788  MWST', 'CHE-123.456.788  MWST',
        "CHE\t123 456 788 MWST", "CHE 123\t456 788 MWST", "CHE123456788\tMWST",
        'CHE+123456788MWST', 'CHE12345678AMWST', 'CHE-123.456.78A MWST',
        'CHE１２３４５６７８８MWST', 'CHE١٢٣٤٥٦٧٨٨MWST',
        "CHE123\x00456788MWST", "\x00CHE123456788MWST", "CHE123456788MWST\x00",
        "\xc2\xa0CHE123456788MWST", "CHE123456788MWST\xe2\x80\x83",
        "CHE123456788\xc2\xa0MWST", 'urn:oid:2.16.756.5.35:CHE123456788MWST',
        'https://uid.admin.ch/CHE123456788MWST', 'CHE123456788MWST extra',
    ];

    public const INVALID_LENGTH = [
        'CHEMWST', 'CHE TVA', 'CHE1IVA', 'CHE12345678MWST', 'CHE1234567880MWST',
        'CHE-12.345.678 MWST', 'CHE-1234.567.880 TVA', 'CHE-1.2.3IVA',
        'CHE 12 345 678 MWST', 'CHE 1234 567 880 IVA', 'CHE 1 2 3 TVA',
    ];

    public const INVALID_CHECKSUM = [
        'CHE123456789MWST', 'CHE123456787TVA', 'CHE000000001IVA',
        'CHE-123.456.789 MWST', 'CHE 123 456 789 TVA',
    ];

    public static function invalid(): array
    {
        $rows = [];
        foreach ([
            [self::INVALID_FORMAT, GenericInvalidReason::InvalidFormat],
            [self::INVALID_LENGTH, GenericInvalidReason::InvalidLength],
            [self::INVALID_CHECKSUM, GenericInvalidReason::InvalidChecksum],
        ] as [$inputs, $reason]) {
            foreach ($inputs as $input) {
                $rows[$reason->name.'-'.count($rows)] = [$input, $reason];
            }
        }
        foreach (['10000022', '00000003'] as $body) {
            foreach (range(0, 9) as $digit) {
                $rows['unusable-'.$body.'-'.$digit] = ['CHE'.$body.$digit.'MWST', GenericInvalidReason::InvalidChecksum];
            }
        }

        return $rows;
    }
}
