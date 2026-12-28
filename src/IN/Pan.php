<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IN;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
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
 * Indian Permanent Account Number: published ten-character structure only.
 * The final alphabetic control is opaque; no local checksum is invented.
 * [UNSOURCED:in-pan-control] All alphabetic final controls remain accepted.
 * ASCII case folding and outer SP/HT/LF/CR/VT/FF are input tolerances.
 * Getters return encoded text, never holder identity or registry status.
 * Sources, rules and limitations: docs/reference/in.md#in-pan-provenance.
 *
 * @link https://www.incometaxindia.gov.in/en/pan PAN identity
 * @link https://www.incometaxindia.gov.in/documents/d/guest/1-permanent-account-number-pan-pdf PAN formation booklet
 * @link https://www.incometax.gov.in/iec/foportal/help/all-topics/e-filing-services/verify%20your%20pan-faq Separate authority verification service
 */
#[NumberType(iso: Iso::IN, kind: Kind::Tax, name: 'Indian Permanent Account Number (structure only)', abbreviation: 'PAN', additionalKinds: [Kind::Person, Kind::Company], id: 'in.pan')]
final readonly class Pan implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = PanFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidPanException::inputTooLarge($value);
            }
            $normalized = strtoupper(trim($value, " \t\n\r\v\f"));
            if (preg_match('/\A[A-Z0-9]+\z/D', $normalized) !== 1) {
                throw InvalidPanException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 10) {
                throw InvalidPanException::invalidLength($normalized);
            }
            if (preg_match('/\A[A-Z]{5}[0-9]{4}[A-Z]\z/D', $normalized) !== 1) {
                throw InvalidPanException::invalidFormat($normalized);
            }
            if (! str_contains('ABCFGHJLPT', $normalized[3]) || substr($normalized, 5, 4) === '0000') {
                throw InvalidPanException::invalidComponent($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidPanException $exception) {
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
        } catch (InvalidPanException) {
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
        } catch (InvalidPanException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    public function getSeries(): string
    {
        return substr($this->value, 0, 3);
    }

    public function getHolderTypeCode(): string
    {
        return $this->value[3];
    }

    public function getNameInitial(): string
    {
        return $this->value[4];
    }

    public function getSerial(): string
    {
        return substr($this->value, 5, 4);
    }

    public function getControlCharacter(): string
    {
        return $this->value[9];
    }

    /** Company PAN with a synthetic A initial, nonzero serial and opaque final letter. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $series = '';
        for ($position = 0; $position < 3; $position++) {
            $series .= $letters[$rng->nextInt(0, 25)];
        }

        return new static(sprintf('%sCA%04d', $series, $rng->nextInt(1, 9_999)).$letters[$rng->nextInt(0, 25)]);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] PanFormat $format = PanFormat::Raw): string
    {
        return match ($format) {
            PanFormat::Raw => $this->value,
            PanFormat::Masked => Mask::window($this->value),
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
