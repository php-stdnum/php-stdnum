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
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Global\Internal\FigiChecksum;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * FIGI 1.3 structure and character-based MOD10 control.
 * No assignment, instrument identity/status or licensing authorization follows.
 * Sources, rules and limitations: docs/reference/banking-and-securities.md#global-figi-provenance.
 *
 * @link https://www.omg.org/spec/FIGI/1.3/PDF OMG FIGI 1.3, sections 6.1.2 and 8.2.4
 * @link https://www.openfigi.com/about/allocation-rules OpenFIGI allocation illustrations
 */
#[GlobalNumberType(kind: Kind::Security, name: 'Financial Instrument Global Identifier', abbreviation: 'FIGI', id: 'global.figi')]
final readonly class Figi implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = FigiFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidFigiException::inputTooLarge($value);
            }
            if (preg_match('/\A[A-Z0-9]+\z/D', $value) !== 1) {
                throw InvalidFigiException::invalidFormat($value);
            }
            if (strlen($value) !== 12) {
                throw InvalidFigiException::invalidLength($value);
            }
            if (preg_match('/\A[B-DF-HJ-NP-TV-Z]{2}G[0-9B-DF-HJ-NP-TV-Z]{8}[0-9]\z/D', $value) !== 1
                || in_array(substr($value, 0, 2), ['BS', 'BM', 'GG', 'GB', 'GH', 'KY', 'VG'], true)) {
                throw InvalidFigiException::invalidFormat($value);
            }
            if (FigiChecksum::checkDigit(substr($value, 0, 11)) !== (int) $value[11]) {
                throw InvalidFigiException::invalidChecksum($value);
            }
            $this->value = $value;
        } catch (InvalidFigiException $exception) {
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
        } catch (InvalidFigiException) {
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
        } catch (InvalidFigiException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local control evidence only, never allocation or status. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Synthetic BB profile structure/control only; now is accepted and ignored. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $alphabet = '0123456789BCDFGHJKLMNPQRSTVWXYZ';
        $body = 'BBG';
        for ($position = 0; $position < 8; $position++) {
            $body .= $alphabet[$rng->nextInt(0, 30)];
        }

        return new static($body.FigiChecksum::checkDigit($body));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function getProviderPrefix(): string
    {
        return substr($this->value, 0, 2);
    }

    public function getBody(): string
    {
        return substr($this->value, 3, 8);
    }

    public function getCheckDigit(): string
    {
        return $this->value[11];
    }

    public function format(#[\SensitiveParameter] FigiFormat $format = FigiFormat::Raw): string
    {
        return match ($format) {
            FigiFormat::Raw => $this->value,
            FigiFormat::Masked => Mask::window($this->value),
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
