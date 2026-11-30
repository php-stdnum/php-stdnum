<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\TravelDocument\Td3;

use Stdnum\Contract\InvalidReason;

enum InvalidTd3Reason: string implements InvalidReason
{
    case InvalidLength = 'invalid_length';
    case InvalidCharacter = 'invalid_character';
    case InvalidDocumentCode = 'invalid_document_code';
    case InvalidIssuingAuthority = 'invalid_issuing_authority';
    case InvalidName = 'invalid_name';
    case InvalidNationality = 'invalid_nationality';
    case InvalidSex = 'invalid_sex';
    case InvalidBirthDate = 'invalid_birth_date';
    case InvalidExpiryDate = 'invalid_expiry_date';
    case InvalidDocumentNumberCheckDigit = 'invalid_document_number_check_digit';
    case InvalidBirthDateCheckDigit = 'invalid_birth_date_check_digit';
    case InvalidExpiryDateCheckDigit = 'invalid_expiry_date_check_digit';
    case InvalidOptionalDataCheckDigit = 'invalid_optional_data_check_digit';
    case InvalidCompositeCheckDigit = 'invalid_composite_check_digit';
}
