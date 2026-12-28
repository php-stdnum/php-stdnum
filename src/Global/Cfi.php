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
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * ISO 10962:2021 six-letter lexical structure, without a checksum.
 * Category/group/attributes are text, not a maintained-list membership claim.
 * [UNSOURCED:global-cfi-combinations-unchecked] retains lexical combinations
 * without importing an incomplete current or historical classification table.
 * Sources, rules and limitations: docs/reference/banking-and-securities.md#global-cfi-provenance.
 *
 * @link https://www.iso.org/standard/81140.html ISO 10962:2021, edition 5
 * @link https://www.six-group.com/en/products-services/financial-information/market-reference-data/data-standards.html SIX maintenance agency
 * @link https://anna-web.org/identifiers/ CFI identity and maintenance
 */
#[GlobalNumberType(kind: Kind::Security, name: 'Classification of Financial Instruments', abbreviation: 'CFI', id: 'global.cfi')]
final readonly class Cfi implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = CfiFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidCfiException::inputTooLarge($value);
            }
            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\A[A-Za-z]+\z/D', $normalized) !== 1) {
                throw InvalidCfiException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 6) {
                throw InvalidCfiException::invalidLength($normalized);
            }
            $this->value = strtoupper($normalized);
        } catch (InvalidCfiException $exception) {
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
        } catch (InvalidCfiException) {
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
        } catch (InvalidCfiException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Lexical structure supplies no independent corroboration. */
    public static function corroboration(): array
    {
        return [];
    }

    /** Synthetic ordinary-share subset from SIX ESXXXX; now is accepted and ignored. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $value = 'ES';
        foreach (['VNRE', 'TU', 'OPF', 'BRN'] as $alphabet) {
            $value .= $alphabet[$rng->nextInt(0, strlen($alphabet) - 1)];
        }

        return new static($value);
    }

    public function category(): string
    {
        return $this->value[0];
    }

    public function group(): string
    {
        return $this->value[1];
    }

    public function attributes(): string
    {
        return substr($this->value, 2, 4);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] CfiFormat $format = CfiFormat::Raw): string
    {
        return match ($format) {
            CfiFormat::Raw => $this->value,
            CfiFormat::Masked => Mask::window($this->value),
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
