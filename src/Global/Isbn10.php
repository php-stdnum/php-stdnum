<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\GlobalNumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Global\Internal\GtinChecksum;
use Stdnum\Global\Internal\Isbn10Checksum;
use Stdnum\Global\Internal\IsbnFaker;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Historical ISBN-10 structure and MOD11, preserving zeros and terminal X.
 * [UNSOURCED:global-isbn10-allocation-unchecked] accepts arithmetic bodies
 * without group/publisher allocation, title identity or book existence checks.
 * Rules, sources and limits: docs/reference/publications-and-products.md#global-isbn10-provenance.
 *
 * @link https://publications.gc.ca/collections/collection_2024/bac-lac/SN3-207-1984-eng.pdf National Library of Canada ISBN Users Manual 1984, pages 7–8
 * @link https://www.isbn.org/faqs_general_questions Historical ISBN terminal X and MOD11
 * @link https://www.loc.gov/marc/bibliographic/bd020.html MARC21 ISBN-10 identity
 * @link https://www.isbn-international.org/range_file_generation Restricted range-data republication
 */
#[GlobalNumberType(kind: Kind::Product, name: 'International Standard Book Number (ISBN-10)', abbreviation: 'ISBN-10', id: 'global.isbn10')]
final readonly class Isbn10 implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = Isbn10Format::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidIsbn10Exception::inputTooLarge($value);
            }
            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\A[0-9]+(?:[- ][0-9]+)*(?:[- ]?[Xx])?\z/D', $normalized) !== 1) {
                throw InvalidIsbn10Exception::invalidFormat($normalized);
            }
            $normalized = strtr($normalized, [' ' => '', '-' => '', 'x' => 'X']);
            if (strlen($normalized) !== 10) {
                throw InvalidIsbn10Exception::invalidLength($normalized);
            }
            if (! Isbn10Checksum::isValid($normalized)) {
                throw InvalidIsbn10Exception::invalidChecksum($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidIsbn10Exception $exception) {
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
        } catch (InvalidIsbn10Exception) {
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
        } catch (InvalidIsbn10Exception $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Historical control only, never publisher allocation or publication identity. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Group-0-shaped body and historical control only; now is ignored. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(IsbnFaker::build10(Fake::rng($seed)));
    }

    /** Arithmetic conversion only: replace the historical control, without assignment claims. */
    public function toIsbn13(): Isbn13
    {
        $body = '978'.substr($this->value, 0, 9);

        return new Isbn13($body.GtinChecksum::checkDigit($body));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] Isbn10Format $format = Isbn10Format::Raw): string
    {
        return match ($format) {
            Isbn10Format::Raw => $this->value,
            Isbn10Format::Masked => Mask::window($this->value, 1, 8),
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
