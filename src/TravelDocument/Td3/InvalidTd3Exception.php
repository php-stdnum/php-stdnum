<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\TravelDocument\Td3;

use DomainException;

/** A safe structural failure with no retained input or previous cause. */
final class InvalidTd3Exception extends DomainException
{
    public function __construct(public readonly InvalidTd3Reason $reason)
    {
        parent::__construct(match ($reason) {
            InvalidTd3Reason::InvalidLength => 'TD3 MRZ requires two exact 44-character lines.',
            InvalidTd3Reason::InvalidCharacter => 'TD3 MRZ requires ASCII A-Z, 0-9 and filler characters.',
            InvalidTd3Reason::InvalidDocumentCode => 'TD3 MRZ requires a passport document code.',
            InvalidTd3Reason::InvalidIssuingAuthority => 'TD3 MRZ issuing authority requires alphabetic characters or fillers.',
            InvalidTd3Reason::InvalidName => 'TD3 MRZ name requires alphabetic characters or fillers.',
            InvalidTd3Reason::InvalidNationality => 'TD3 MRZ nationality requires alphabetic characters or fillers.',
            InvalidTd3Reason::InvalidSex => 'TD3 MRZ sex requires M, F or a filler.',
            InvalidTd3Reason::InvalidBirthDate => 'TD3 MRZ birth date requires a possible YYMMDD pattern.',
            InvalidTd3Reason::InvalidExpiryDate => 'TD3 MRZ expiry date requires a possible numeric YYMMDD pattern.',
            InvalidTd3Reason::InvalidDocumentNumberCheckDigit => 'TD3 MRZ document number check digit is inconsistent.',
            InvalidTd3Reason::InvalidBirthDateCheckDigit => 'TD3 MRZ birth date check digit is inconsistent.',
            InvalidTd3Reason::InvalidExpiryDateCheckDigit => 'TD3 MRZ expiry date check digit is inconsistent.',
            InvalidTd3Reason::InvalidOptionalDataCheckDigit => 'TD3 MRZ optional data check digit is inconsistent.',
            InvalidTd3Reason::InvalidCompositeCheckDigit => 'TD3 MRZ composite check digit is inconsistent.',
        });
    }
}
