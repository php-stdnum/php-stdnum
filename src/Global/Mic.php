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
 * ISO 10383:2012 four-character lexical structure, without a checksum.
 * Operating/segment relationships and status require the separate SWIFT register.
 * Sources, rules and limitations: docs/reference/banking-and-securities.md#global-mic-provenance.
 *
 * @link https://www.iso.org/standard/61067.html ISO 10383:2012, edition 3
 * @link https://www.iso20022.org/market-identifier-codes SWIFT registration authority
 * @link https://www.iso20022.org/sites/default/files/2023-01/FAQ_ISO_10383_January2023.pdf RA grammar and maintenance
 */
#[GlobalNumberType(kind: Kind::Security, name: 'Market Identifier Code', abbreviation: 'MIC', id: 'global.mic')]
final readonly class Mic implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = MicFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidMicException::inputTooLarge($value);
            }
            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\A[A-Za-z0-9]+\z/D', $normalized) !== 1) {
                throw InvalidMicException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 4) {
                throw InvalidMicException::invalidLength($normalized);
            }
            $this->value = strtoupper($normalized);
        } catch (InvalidMicException $exception) {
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
        } catch (InvalidMicException) {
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
        } catch (InvalidMicException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Syntax does not corroborate registration or market status. */
    public static function corroboration(): array
    {
        return [];
    }

    /** Four local alphabet draws; no registration claim. now is accepted and ignored. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $value = '';
        for ($position = 0; $position < 4; $position++) {
            $value .= $alphabet[$rng->nextInt(0, 35)];
        }

        return new static($value);
    }

    public function code(): string
    {
        return $this->value;
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] MicFormat $format = MicFormat::Raw): string
    {
        return match ($format) {
            MicFormat::Raw => $this->value,
            MicFormat::Masked => Mask::window($this->value),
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
