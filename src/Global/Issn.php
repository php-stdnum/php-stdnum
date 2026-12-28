<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonSerializable;
use Stdnum\Attribute\GlobalNumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Global\Internal\GtinChecksum;
use Stdnum\Global\Internal\IssnChecksum;
use Stdnum\Global\Internal\IssnFaker;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * ISSN structure and MOD11, preserving zeros and terminal X.
 * Assignment, publication metadata/status and ISSN-L/H relationships are not
 * inferred. Rules and limitations: docs/reference/publications-and-products.md#global-issn-provenance.
 *
 * @link https://www.issn.org/understanding-the-issn/assignment-rules/issn-manual-2/ ISSN Manual, December 2024 edition, current compilation November 2026
 * @link https://www.loc.gov/issn/basics/basics-checkdigit.html ISSN control, weights 8 through 2
 * @link https://ref.gs1.org/standards/genspecs/26.0.0/ Explicit 977 commercial representation
 */
#[GlobalNumberType(kind: Kind::Product, name: 'International Standard Serial Number', abbreviation: 'ISSN', id: 'global.issn')]
final readonly class Issn implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = IssnFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidIssnException::inputTooLarge($value);
            }
            $normalized = trim($value, " \t\n\r\v\f");
            if (str_starts_with($normalized, 'ISSN ')) {
                $normalized = substr($normalized, 5);
            }
            if (str_contains($normalized, '-')) {
                if (preg_match('/\A[0-9]{4}-[0-9]{3}[0-9Xx]\z/D', $normalized) !== 1) {
                    throw InvalidIssnException::invalidFormat($normalized);
                }
                $normalized = str_replace('-', '', $normalized);
            } elseif (preg_match('/\A[0-9]+[Xx]?\z/D', $normalized) !== 1) {
                throw InvalidIssnException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 8) {
                throw InvalidIssnException::invalidLength($normalized);
            }
            $normalized = strtr($normalized, ['x' => 'X']);
            if (! IssnChecksum::isValid($normalized)) {
                throw InvalidIssnException::invalidChecksum($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidIssnException $exception) {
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
        } catch (InvalidIssnException) {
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
        } catch (InvalidIssnException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Structural control only, never publication assignment or status. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** First digit 0..8, six decimal draws and MOD11 only; now is ignored. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(IssnFaker::build(Fake::rng($seed)));
    }

    /**
     * Arithmetic 977 representation only; the variant remains in the returned GTIN.
     *
     * @throws InvalidArgumentException unless the variant is two ASCII digits.
     */
    public function toGtin13(#[\SensitiveParameter] string $variant = '00'): Gtin13
    {
        if (preg_match('/\A[0-9]{2}\z/D', $variant) !== 1) {
            throw new InvalidArgumentException('ISSN commercial variant requires exactly two ASCII decimal digits.');
        }
        $body = '977'.substr($this->value, 0, 7).$variant;

        return new Gtin13($body.GtinChecksum::checkDigit($body));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] IssnFormat $format = IssnFormat::Raw): string
    {
        return match ($format) {
            IssnFormat::Raw => $this->value,
            IssnFormat::Masked => Mask::window($this->value, 1, 6),
            IssnFormat::Separated => substr($this->value, 0, 4).'-'.substr($this->value, 4),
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
