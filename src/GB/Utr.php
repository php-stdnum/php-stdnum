<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\GB\Internal\UtrChecksum;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\UnsupportedIdentifiers;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Ten-digit Unique Taxpayer Reference, checked structurally using HMRC's
 * published leading-control equation. No holder, issuance or account status
 * is inferred, nor is every historical or future allocation certified.
 *
 * Outer SP/HT/LF/CR/VT/FF, visual ASCII spaces and one leading or trailing K
 * (ASCII case-insensitive) are accepted. K is Self Assessment presentation
 * context only and is omitted from canonical text without a status inference.
 * The thirteen-digit service presentation is explicitly unsupported: component
 * positions are not established, so no digits are discarded to invent a core.
 * Other HMRC references, VAT, NINO and Companies House numbers are distinct.
 *
 * Rules, source versions and limitations: docs/reference/gb.md#gb-utr-provenance
 *
 * @link https://www.gov.uk/find-utr-number HMRC ten-digit UTR identity and taxpayer contexts
 * @link https://github.com/hmrc/reference-checker/tree/9947ea00053ebfd91b8a7968262baabc25f345b1 Issuer-published UTR equation and Self Assessment K envelope
 * @link https://design.tax.service.gov.uk/hmrc-design-patterns/unique-taxpayer-reference/ HMRC visual spaces and longer service presentations
 * @link https://github.com/hmrc/domain Distinct Self Assessment and Corporation Tax UTR domain types
 */
#[NumberType(
    iso: Iso::GB,
    kind: Kind::Tax,
    name: 'Unique Taxpayer Reference (structure only)',
    abbreviation: 'UTR',
    id: 'gb.utr',
)]
final readonly class Utr implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = UtrFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidUtrException::inputTooLarge($value);
            }

            $normalized = strtr(str_replace(' ', '', trim($value, " \t\n\r\v\f")), ['k' => 'K']);
            if (preg_match('/\A(?:K?[0-9]+|[0-9]+K)\z/D', $normalized) !== 1) {
                throw InvalidUtrException::invalidFormat($normalized);
            }
            if (str_starts_with($normalized, 'K')) {
                $normalized = substr($normalized, 1);
            } elseif (str_ends_with($normalized, 'K')) {
                $normalized = substr($normalized, 0, -1);
            }
            if (strlen($normalized) !== 10) {
                if (UnsupportedIdentifiers::isDeclaredClass(self::class, $normalized)) {
                    throw InvalidUtrException::unsupportedPresentation($normalized);
                }

                throw InvalidUtrException::invalidLength($normalized);
            }
            if (! UtrChecksum::isValid($normalized)) {
                throw InvalidUtrException::invalidChecksum($normalized);
            }

            $this->value = $normalized;
        } catch (InvalidUtrException $exception) {
            throw $exception->forInput($value);
        }
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidUtrException) {
            return null;
        }
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return self::tryParse($value) !== null;
    }

    public static function check(#[\SensitiveParameter] string $value): ?InvalidReason
    {
        try {
            new self($value);

            return null;
        } catch (InvalidUtrException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /**
     * One bounded nine-digit body draw and HMRC's leading control; now is ignored.
     * Generated values can coincide with taxpayers' numbers. Issuance,
     * non-issuance, reservation, uniqueness and taxpayer identity are not promised.
     */
    public static function fake(?int $seed = null, ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);
        $body = sprintf('%09d', $rng->nextInt(0, 999_999_999));

        return new static(UtrChecksum::calculate($body).$body);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(UtrFormat $format = UtrFormat::Raw): string
    {
        return match ($format) {
            UtrFormat::Raw => $this->value,
            UtrFormat::Masked => Mask::window($this->value),
            UtrFormat::Separated => substr($this->value, 0, 5).' '.substr($this->value, 5),
        };
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /** @return array<never, never> */
    public function __debugInfo(): array
    {
        return [];
    }
}
