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
 * ISO 4914:2021 Unique Product Identifier for OTC derivatives (docs/reference/banking-and-securities.md#global-upi-provenance).
 * [UNSOURCED:global-upi-allocation-unchecked] Product records and environment membership require registry evidence.
 */
#[GlobalNumberType(kind: Kind::Security, name: 'Unique Product Identifier', abbreviation: 'UPI', id: 'global.upi')]
final readonly class Upi implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = UpiFormat::class;

    private const ALPHABET = '0123456789BCDFGHJKLMNPQRSTVWXZ';

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidUpiException::inputTooLarge($value);
        }
        if ($value === '' || strspn($value, self::ALPHABET) !== strlen($value)) {
            throw InvalidUpiException::invalidFormat($value);
        }
        if (strlen($value) !== 12) {
            throw InvalidUpiException::invalidLength($value);
        }
        if (! str_starts_with($value, 'QZ')) {
            throw InvalidUpiException::invalidComponent($value);
        }
        if ($value[11] !== self::checkCharacter(substr($value, 0, 11))) {
            throw InvalidUpiException::invalidChecksum($value);
        }
        $this->value = $value;
    }

    /** ISO 4914 Annex C hybrid MOD 31,30 over the prefix and the nine body symbols. */
    private static function checkCharacter(#[\SensitiveParameter] string $base): string
    {
        $product = 30;
        foreach (str_split($base) as $symbol) {
            $sum = ($product + (int) strpos(self::ALPHABET, $symbol)) % 30;
            $product = (2 * ($sum === 0 ? 30 : $sum)) % 31;
        }

        return self::ALPHABET[(31 - $product) % 30];
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidUpiException) {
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
        } catch (InvalidUpiException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Arithmetic only; never allocation or holder identity. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Nine synthetic body symbols and their control, without reference data. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $base = 'QZ';
        for ($i = 0; $i < 9; $i++) {
            $base .= self::ALPHABET[$rng->nextInt(0, 29)];
        }

        return new static($base.self::checkCharacter($base));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] UpiFormat $format = UpiFormat::Raw): string
    {
        return match ($format) {
            UpiFormat::Raw => $this->value,
            UpiFormat::Masked => Mask::window($this->value),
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
