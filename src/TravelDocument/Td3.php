<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\TravelDocument;

use LogicException;
use SensitiveParameter;
use SensitiveParameterValue;
use Stdnum\TravelDocument\Td3\InvalidTd3Exception;
use Stdnum\TravelDocument\Td3\InvalidTd3Reason;
use Stdnum\TravelDocument\Td3\MrzDate;

/**
 * ICAO TD3 MRZ text and checksum consistency, never passport authenticity.
 * Explicit getters disclose sensitive source data. No century is inferred.
 * Sources, rules and limitations: docs/reference/travel.md#icao-td3-mrz.
 *
 * @link https://www.icao.int/sites/default/files/publications/DocSeries/9303_p3_cons_en.pdf Part 3 §§4.6–4.9
 * @link https://www.icao.int/sites/default/files/publications/DocSeries/9303_p4_cons_en.pdf Part 4 §§4.2–4.4, amended 20 February 2026
 */
final readonly class Td3
{
    private SensitiveParameterValue $lines;

    public function __construct(#[SensitiveParameter] string $line1, #[SensitiveParameter] string $line2)
    {
        // Refuse length before scanning or deriving copies of untrusted input.
        if (strlen($line1) !== 44 || strlen($line2) !== 44) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidLength);
        }
        if (preg_match('/\A[A-Z0-9<]{44}\z/', $line1) !== 1 || preg_match('/\A[A-Z0-9<]{44}\z/', $line2) !== 1) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidCharacter);
        }
        // Historical secondary codes remain readable: issuance context is absent.
        if (preg_match('/\AP[A-Z<]\z/', substr($line1, 0, 2)) !== 1) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidDocumentCode);
        }
        if (preg_match('/\A[A-Z<]{3}\z/', substr($line1, 2, 3)) !== 1) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidIssuingAuthority);
        }
        if (preg_match('/\A[A-Z<]{39}\z/', substr($line1, 5)) !== 1) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidName);
        }
        if (preg_match('/\A[A-Z<]{3}\z/', substr($line2, 10, 3)) !== 1) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidNationality);
        }
        if (! str_contains('MF<', $line2[20])) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidSex);
        }
        if (! MrzDate::isPossible(substr($line2, 13, 6))) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidBirthDate);
        }
        $expiry = substr($line2, 21, 6);
        if (preg_match('/\A[0-9]{6}\z/', $expiry) !== 1 || ! MrzDate::isPossible($expiry)) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidExpiryDate);
        }
        if (self::digit(substr($line2, 0, 9)) !== $line2[9]) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidDocumentNumberCheckDigit);
        }
        if (self::digit(substr($line2, 13, 6)) !== $line2[19]) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidBirthDateCheckDigit);
        }
        if (self::digit($expiry) !== $line2[27]) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidExpiryDateCheckDigit);
        }
        $optional = substr($line2, 28, 14);
        if (self::digit($optional) !== $line2[42] && ! ($optional === '<<<<<<<<<<<<<<' && $line2[42] === '<')) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidOptionalDataCheckDigit);
        }
        // The weights continue across the concatenated fields, including controls.
        $composite = substr($line2, 0, 10).substr($line2, 13, 7).substr($line2, 21, 22);
        if (self::digit($composite) !== $line2[43]) {
            throw new InvalidTd3Exception(InvalidTd3Reason::InvalidCompositeCheckDigit);
        }
        $this->lines = new SensitiveParameterValue([$line1, $line2]);
    }

    public static function parse(#[SensitiveParameter] string $line1, #[SensitiveParameter] string $line2): self
    {
        return new self($line1, $line2);
    }

    public static function tryParse(#[SensitiveParameter] string $line1, #[SensitiveParameter] string $line2): ?self
    {
        try {
            return new self($line1, $line2);
        } catch (InvalidTd3Exception) {
            return null;
        }
    }

    /** Whether the supported MRZ checks pass; no actual document-validity claim. */
    public static function isValid(#[SensitiveParameter] string $line1, #[SensitiveParameter] string $line2): bool
    {
        return self::tryParse($line1, $line2) !== null;
    }

    public static function check(#[SensitiveParameter] string $line1, #[SensitiveParameter] string $line2): ?InvalidTd3Reason
    {
        try {
            new self($line1, $line2);

            return null;
        } catch (InvalidTd3Exception $exception) {
            return $exception->reason;
        }
    }

    /** Explicit disclosure of both complete source lines, including controls.
     * @return array{string, string}
     */
    public function rawLines(): array
    {
        /** @var array{string, string} */
        return $this->lines->getValue();
    }

    public function getDocumentCode(): string
    {
        return substr($this->rawLines()[0], 0, 2);
    }

    /** Current Part 4 §4.4 table membership, not issuance/retirement compliance. */
    public function hasHarmonizedDocumentCode(): bool
    {
        return in_array($this->getDocumentCode(), ['PP', 'PE', 'PD', 'PO', 'PR', 'PT', 'PS', 'PL', 'PM'], true);
    }

    public function getIssuingAuthority(): string
    {
        return substr($this->rawLines()[0], 2, 3);
    }

    /** All 39 encoded positions, without reconstructing a full legal name. */
    public function getNameField(): string
    {
        return substr($this->rawLines()[0], 5);
    }

    public function getDocumentNumberField(): string
    {
        return substr($this->rawLines()[1], 0, 9);
    }

    /** Padding removed; internal fillers cannot be reversed to VIZ punctuation. */
    public function getDocumentNumber(): string
    {
        return rtrim($this->getDocumentNumberField(), '<');
    }

    public function getNationality(): string
    {
        return substr($this->rawLines()[1], 10, 3);
    }

    public function getBirthDate(): MrzDate
    {
        return new MrzDate(substr($this->rawLines()[1], 13, 6));
    }

    public function getSex(): string
    {
        return $this->rawLines()[1][20];
    }

    public function getExpiryDate(): MrzDate
    {
        return new MrzDate(substr($this->rawLines()[1], 21, 6));
    }

    public function getOptionalData(): string
    {
        return substr($this->rawLines()[1], 28, 14);
    }

    /** @return array{mrz: string} */
    public function __debugInfo(): array
    {
        return ['mrz' => '[REDACTED]'];
    }

    /** @return array<never, never> */
    public function __serialize(): array
    {
        throw new LogicException('TD3 MRZ native serialization is disabled.');
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(#[SensitiveParameter] array $data): void
    {
        throw new LogicException('TD3 MRZ native deserialization is disabled.');
    }

    /** The caller has restricted the field to the MRZ alphabet. */
    private static function digit(#[SensitiveParameter] string $field): string
    {
        $sum = 0;
        foreach (str_split($field) as $index => $character) {
            $value = match (true) {
                $character === '<' => 0,
                ctype_digit($character) => (int) $character,
                default => ord($character) - 55,
            };
            $sum += $value * [7, 3, 1][$index % 3];
        }

        return (string) ($sum % 10);
    }
}
