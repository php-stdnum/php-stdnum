<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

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
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stdnum\US\Internal\RtnChecksum;
use Stringable;

/**
 * Nine-digit ABA routing structure and control, without bank/status lookup.
 *
 * Series describe prefixes only; historical thrift and special-purpose numbers
 * remain distinct from ordinary routing numbers. No assignment, bank identity
 * or ACH/Fedwire eligibility is inferred. Bare ASCII digits preserve every zero.
 * Sources, rules and limitations: docs/reference/us.md#us-rtn-provenance.
 *
 * @link https://www.aba.com/news-research/analysis-guides/routing-number-policy-procedures Section IV, routing number structure
 * @link https://risk.lexisnexis.com/-/media/files/financial%20services/articles/routing%20number%20policy_2026.pdf Revised September 2025, section IV
 * @link https://fraser.stlouisfed.org/title/federal-reserve-bank-new-york-circulars-466/8203-addition-check-digit-routing-number-field-checks-496539/fulltext Routing-field MOD10, weights 3,7,1
 */
#[NumberType(iso: Iso::US, kind: Kind::Bank, name: 'ABA Routing Transit Number', abbreviation: 'RTN', id: 'us.rtn')]
final readonly class Rtn implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = RtnFormat::class;

    public string $value;

    private RtnSeries $series;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidRtnException::inputTooLarge($value);
            }
            if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
                throw InvalidRtnException::invalidFormat($value);
            }
            if (strlen($value) !== 9) {
                throw InvalidRtnException::invalidLength($value);
            }

            $prefix = (int) substr($value, 0, 2);
            $this->series = match (true) {
                $prefix === 0 => RtnSeries::Government,
                $prefix <= 12 => RtnSeries::Regular,
                $prefix >= 21 && $prefix <= 32 => RtnSeries::Thrift,
                $prefix >= 61 && $prefix <= 72 => RtnSeries::ElectronicTransaction,
                $prefix === 80 => RtnSeries::TravelersCheck,
                default => throw InvalidRtnException::invalidPrefix($value),
            };
            if (RtnChecksum::checkDigit(substr($value, 0, 8)) !== (int) $value[8]) {
                throw InvalidRtnException::invalidChecksum($value);
            }
            $this->value = $value;
        } catch (InvalidRtnException $exception) {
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
        } catch (InvalidRtnException) {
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
        } catch (InvalidRtnException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local checksum evidence, never a live bank registry. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /**
     * Two local draws: ordinary prefix 01–12, then six data digits and control.
     * Synthetic structure only; no assignment, nonassignment or uniqueness promise.
     * now is accepted for the common Faker contract and ignored.
     */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $body = sprintf('%02d%06d', $rng->nextInt(1, 12), $rng->nextInt(0, 999_999));

        return new static($body.RtnChecksum::checkDigit($body));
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
        return substr($this->value, 0, 8);
    }

    public function getPrefix(): string
    {
        return substr($this->value, 0, 2);
    }

    public function getFederalReserveRoutingSymbol(): string
    {
        return substr($this->value, 0, 4);
    }

    public function getInstitutionIdentifier(): string
    {
        return substr($this->value, 4, 4);
    }

    public function getCheckDigit(): string
    {
        return $this->value[8];
    }

    public function getSeries(): RtnSeries
    {
        return $this->series;
    }

    public function format(#[\SensitiveParameter] RtnFormat $format = RtnFormat::Raw): string
    {
        return match ($format) {
            RtnFormat::Raw => $this->value,
            RtnFormat::Masked => Mask::window($this->value),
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
