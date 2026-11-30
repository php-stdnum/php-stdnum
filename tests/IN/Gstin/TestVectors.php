<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\IN\Gstin;

/** Published structural illustration plus synthetic category envelopes, no issued personal identity. */
final class TestVectors
{
    // Gujarat Tax Department GST migration FAQ07Nov2016, question10:
    //22AAAAA0000A1Z5 is an illustration of the fields, not registration proof.
    public const ACCEPTED = [
        '22AAAAA0000A1Z5',
        '27AAAPA0001A1Z0',
        '27AAAPA0001A1S0',
        '27AAAPA0001A1C0',
        '27AAAPA0001A1D0',
        '27AAAA00001A1D0',
        '0717USA12345NFT',
        '9926USA00001NF0',
        '000000000000000',
    ];

    public const UNSUPPORTED = ['2217AAA00001UIN', '2226IND00001ONP'];

    // Forbidden punctuation independently covers every position of the sourced
    // ASCII alphanumeric envelope; the state field is specifically numeric.
    public const REJECTED = [
        '27AAAPA0001A1Z', '27AAAPA0001A1Z00', 'AA27AAAPA0001A1Z',
        '!7AAAPA0001A1Z0', '2!AAAPA0001A1Z0', '27!AAPA0001A1Z0',
        '27A!APA0001A1Z0', '27AA!PA0001A1Z0', '27AAA!A0001A1Z0',
        '27AAAP!0001A1Z0', '27AAAPA!001A1Z0', '27AAAPA0!01A1Z0',
        '27AAAPA00!1A1Z0', '27AAAPA000!A1Z0', '27AAAPA0001!1Z0',
        '27AAAPA0001A!Z0', '27AAAPA0001A1!0', '27AAAPA0001A1Z!',
        'A7AAAPA0001A1Z0', '2AAAAPA0001A1Z0',
    ];
    // Standard fixture names consumed by the registry-driven boundary sweeps.
    public const VALID = self::ACCEPTED;

    public const INVALID = self::REJECTED;
}
