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
use Stdnum\Registry\UnsupportedIdentifiers;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Indian GSTIN, restricted to the qualified fifteen-character envelope.
 * State2, national reference10, entity2 and final control1 remain opaque text.
 * No state allocation, category, PAN/TAN identity or checksum is inferred.
 * [UNSOURCED:in-gstin-formation] The qualified envelope permits unallocated
 * state/entity codes and incorrect controls; it is not full formation validation.
 * Special registrations are not forced through ordinary PAN-plus-Z formation.
 * Documented UIN/ONP envelopes identify a separate unsupported register context.
 * ASCII case and outer SP/HT/LF/CR/VT/FF are tolerated; no separators are removed.
 * Sources, rules and limitations: docs/reference/in.md#in-gstin-provenance.
 *
 * @link https://cbic-gst.gov.in/pdf/05052020-CGST-Rules-2017-Part-A-Rules.pdf Rule10 names the GSTIN components
 * @link https://tutorial.gst.gov.in/userguide/taxpayersdashboard/Search_Taxpayer_manual.htm Separate taxpayer registration search
 * @link https://ddvat.gov.in/docs/User_Manuals/GST%20User%20Manual/Taxpayer%20TDS%20%28Department%29-Presentation.pdf Special registration structures
 */
#[NumberType(iso: Iso::IN, kind: Kind::Vat, name: 'Indian GST identification number (envelope only)', abbreviation: 'GSTIN', additionalKinds: [Kind::Tax, Kind::Person, Kind::Company], id: 'in.gstin')]
final readonly class Gstin implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use SerializesIdentifier;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidGstinException::inputTooLarge($value);
            }
            $normalized = strtoupper(trim($value, " \t\n\r\v\f"));
            if (preg_match('/\A[A-Z0-9]+\z/D', $normalized) !== 1) {
                throw InvalidGstinException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 15) {
                throw InvalidGstinException::invalidLength($normalized);
            }
            if (preg_match('/\A[0-9]{2}[A-Z0-9]{13}\z/D', $normalized) !== 1) {
                throw InvalidGstinException::invalidFormat($normalized);
            }
            if (UnsupportedIdentifiers::isDeclaredClass(self::class, $normalized)) {
                throw InvalidGstinException::unsupportedIdentifier($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidGstinException $exception) {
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
        } catch (InvalidGstinException) {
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
        } catch (InvalidGstinException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    public function getStateCode(): string
    {
        return substr($this->value, 0, 2);
    }

    public function getNationalIdentifier(): string
    {
        return substr($this->value, 2, 10);
    }

    public function getEntityCode(): string
    {
        return substr($this->value, 12, 2);
    }

    public function getCheckCharacter(): string
    {
        return $this->value[14];
    }

    /** Ordinary PAN-based registration with the India Compliance v16.11.1 receiving control. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $body = '22'.Pan::fake(seed: $seed, now: $now)->compact().'1Z';
        $sum = 0;
        foreach (str_split($body) as $position => $character) {
            $weight = 1 + $position % 2;
            $weighted = intval($character, 36) * $weight;
            $sum += intdiv($weighted, 36) + $weighted % 36;
        }
        $control = (36 - $sum % 36) % 36;

        return new static($body.strtoupper(base_convert((string) $control, 10, 36)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] GstinFormat $format = GstinFormat::Raw): string
    {
        return match ($format) {
            GstinFormat::Raw => $this->value,
            GstinFormat::Masked => Mask::window($this->value),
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
