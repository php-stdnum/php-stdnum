<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Algorithm\Luhn;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Italian human-medicine package authorisation code. See it.aic.
 *
 * @see https://www.gazzettaufficiale.it/eli/gu/2025/07/09/157/sg/pdf
 */
#[NumberType(iso: Iso::IT, kind: Kind::Product, name: 'Italian human-medicine package authorisation code', localName: 'Codice di autorizzazione all’immissione in commercio', abbreviation: 'AIC', id: 'it.aic')]
final readonly class Aic implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = AicFormat::class;

    private const BASE32 = '0123456789BCDFGHJKLMNPQRSTUVWXYZ';

    private const RADIX32 = '0123456789abcdefghijklmnopqrstuv';

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidAicException::inputTooLarge($value);
        }
        if (strlen($value) === 6 && strspn($value, self::BASE32) === 6) {
            $radix = strtr($value, self::BASE32, self::RADIX32);
            $decimal = str_pad(base_convert($radix, 32, 10), 9, '0', STR_PAD_LEFT);
        } elseif (preg_match('/\AA([0-9]{9})\z/D', $value, $match) === 1) {
            $decimal = $match[1];
        } else {
            if (! ctype_digit($value)) {
                throw InvalidAicException::invalidFormat($value);
            }
            if (strlen($value) !== 9) {
                throw InvalidAicException::invalidLength($value);
            }
            $decimal = $value;
        }
        if ($decimal[0] !== '0') {
            throw InvalidAicException::invalidComponent($value);
        }
        // The Ministry takes the residue itself, not the Luhn complement.
        if (Luhn::checksum(substr($decimal, 0, 8).'0') !== (int) $decimal[8]) {
            throw InvalidAicException::invalidChecksum($value);
        }
        $this->value = $decimal;
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidAicException) {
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
        } catch (InvalidAicException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $body = sprintf('0%07d', Fake::rng($seed)->nextInt(0, 9_999_999));

        return new static($body.Luhn::checksum($body.'0'));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] AicFormat $format = AicFormat::Raw): string
    {
        return match ($format) {
            AicFormat::Raw => $this->value(),
            AicFormat::Masked => Mask::window($this->value()),
            AicFormat::Base32 => str_pad(strtr(base_convert($this->value, 10, 32), self::RADIX32, self::BASE32), 6, '0', STR_PAD_LEFT),
        };
    }

    public function jsonSerialize(): string
    {
        return $this->format();
    }

    public function __toString(): string
    {
        return $this->format();
    }
}
