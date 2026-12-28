<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Algorithm\Iso7064Mod97_10;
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
 * Research Organization Registry identifier (docs/reference/publications-and-products.md#global-ror-provenance).
 * [UNSOURCED:global-ror-allocation-unchecked] No offline test for assignment, status or resolution.
 */
#[GlobalNumberType(kind: Kind::PublicIdentity, name: 'Research Organization Registry identifier', abbreviation: 'ROR', id: 'global.ror')]
final readonly class Ror implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = RorFormat::class;

    private const CROCKFORD = '0123456789abcdefghjkmnpqrstvwxyz';

    private const RADIX_32 = '0123456789abcdefghijklmnopqrstuv';

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidRorException::inputTooLarge($value);
        }
        if (preg_match('~\A(?:(?:https://)?ror\.org/)?([0-9a-hjkmnp-tv-z]+)\z~D', $value, $match) !== 1) {
            throw InvalidRorException::invalidFormat($value);
        }
        $core = $match[1];
        if (strlen($core) !== 9) {
            throw InvalidRorException::invalidLength($value);
        }
        $control = substr($core, -2);
        if ($core[0] !== '0' || ! ctype_digit($control)) {
            throw InvalidRorException::invalidFormat($value);
        }
        $body = strtr(substr($core, 1, 6), self::CROCKFORD, self::RADIX_32);
        $decimal = base_convert($body, 32, 10);
        if ($control !== Iso7064Mod97_10::checkDigits($decimal)) {
            throw InvalidRorException::invalidChecksum($value);
        }
        $this->value = $core;
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidRorException) {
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
        } catch (InvalidRorException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Arithmetic only; never allocation or holder identity. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Sample the issuer-documented integer range for local fixtures. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $decimal = (string) Fake::rng($seed)->nextInt(0, 200_000_000);
        $body = strtr(base_convert($decimal, 10, 32), self::RADIX_32, self::CROCKFORD);

        return new static('0'.str_pad($body, 6, '0', STR_PAD_LEFT).Iso7064Mod97_10::checkDigits($decimal));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] RorFormat $format = RorFormat::Raw): string
    {
        return match ($format) {
            RorFormat::Raw => $this->value,
            RorFormat::Masked => Mask::window($this->value),
            RorFormat::Uri => 'https://ror.org/'.$this->value,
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
