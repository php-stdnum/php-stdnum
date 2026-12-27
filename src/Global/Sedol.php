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
use Stdnum\Global\Internal\SedolChecksum;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Modern and legacy numeric SEDOL structure and LSEG MOD10 control.
 * No assignment, instrument identity/status or licensing authorization follows.
 * Sources, rules and limitations: docs/reference/banking-and-securities.md#global-sedol-provenance.
 *
 * @link https://www.lseg.com/content/dam/lseg/en_us/documents/sedol/sedol-masterfile-service-and-technical-guide.pdf v8.9 sections 9.1–9.5
 * @link https://www.lseg.com/content/dam/lseg/en_us/documents/sedol/sedol-masterfile-service-and-technical-guide-v8.8.pdf Historical sections 8.1–8.5
 * @link https://www.lseg.com/content/dam/lseg/en_us/documents/sedol/sedol-masterfile-pricing-and-policy-guidelines-2026.pdf Separate data usage policy
 */
#[GlobalNumberType(kind: Kind::Security, name: 'Stock Exchange Daily Official List number', abbreviation: 'SEDOL', id: 'global.sedol')]
final readonly class Sedol implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = SedolFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidSedolException::inputTooLarge($value);
            }
            if (preg_match('/\A[A-Z0-9]+\z/D', $value) !== 1) {
                throw InvalidSedolException::invalidFormat($value);
            }
            if (strlen($value) !== 7) {
                throw InvalidSedolException::invalidLength($value);
            }
            if (preg_match('/\A(?:[0-9]{6}|[B-DF-HJ-NP-TV-Z][0-9B-DF-HJ-NP-TV-Z]{5})[0-9]\z/D', $value) !== 1) {
                throw InvalidSedolException::invalidFormat($value);
            }
            if (SedolChecksum::checkDigit(substr($value, 0, 6)) !== (int) $value[6]) {
                throw InvalidSedolException::invalidChecksum($value);
            }
            $this->value = $value;
        } catch (InvalidSedolException $exception) {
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
        } catch (InvalidSedolException) {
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
        } catch (InvalidSedolException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local control evidence only, never allocation or status. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Modern synthetic structure/control only; now is accepted and ignored. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $consonants = 'BCDFGHJKLMNPQRSTVWXYZ';
        $alphabet = '0123456789'.$consonants;
        $body = $consonants[$rng->nextInt(0, 20)];
        for ($position = 0; $position < 5; $position++) {
            $body .= $alphabet[$rng->nextInt(0, 30)];
        }

        return new static($body.SedolChecksum::checkDigit($body));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function getBody(): string
    {
        return substr($this->value, 0, 6);
    }

    public function getCheckDigit(): string
    {
        return $this->value[6];
    }

    public function format(#[\SensitiveParameter] SedolFormat $format = SedolFormat::Raw): string
    {
        return match ($format) {
            SedolFormat::Raw => $this->value,
            SedolFormat::Masked => Mask::window($this->value),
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
