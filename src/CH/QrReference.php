<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\CH\Internal\QrReferenceCheck;
use Stdnum\CH\Internal\QrReferenceFaker;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Standard 27-digit SIX QR Reference, preserving leading zeros.
 * Local syntax and control only; payment pairing and currency require context.
 * Sources, rules and limitations: docs/reference/ch.md#ch-qr-reference-provenance.
 *
 * @link https://www.six-group.com/dam/download/banking-services/standardization/qr-bill/ig-qr-bill-v2.3-en.pdf
 * @link https://www.six-group.com/dam/download/banking-services/standardization/qr-bill/ig-qr-bill-v2.4-en.pdf
 */
#[NumberType(iso: Iso::CH, kind: Kind::Bank, name: 'QR Reference', localName: 'QR-Referenz', id: 'ch.qr_reference')]
final readonly class QrReference implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = QrReferenceFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidQrReferenceException::inputTooLarge($value);
            }
            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\A[0-9]+\z/D', $normalized) !== 1) {
                if (preg_match('/\A[0-9]{2}(?: [0-9]{5}){5}\z/D', $normalized) !== 1) {
                    throw InvalidQrReferenceException::invalidFormat($normalized);
                }
                $normalized = str_replace(' ', '', $normalized);
            }
            if (strlen($normalized) !== 27) {
                throw InvalidQrReferenceException::invalidLength($normalized);
            }
            if ($normalized === str_repeat('0', 27)) {
                throw InvalidQrReferenceException::invalidComponent($normalized);
            }
            if (QrReferenceCheck::digit(substr($normalized, 0, 26)) !== $normalized[26]) {
                throw InvalidQrReferenceException::invalidChecksum($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidQrReferenceException $exception) {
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
        } catch (InvalidQrReferenceException) {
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
        } catch (InvalidQrReferenceException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local control evidence, without creditor or invoice attribution. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Synthetic local structure and control only; now is ignored without inspection. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(QrReferenceFaker::build(Fake::rng($seed)));
    }

    public function getReference(): string
    {
        return substr($this->value, 0, 26);
    }

    public function getCheckDigit(): string
    {
        return substr($this->value, 26);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] QrReferenceFormat $format = QrReferenceFormat::Raw): string
    {
        return match ($format) {
            QrReferenceFormat::Raw => $this->value,
            QrReferenceFormat::Masked => Mask::window($this->value),
            QrReferenceFormat::Separated => substr($this->value, 0, 2).' '.implode(' ', str_split(substr($this->value, 2), 5)),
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
}
