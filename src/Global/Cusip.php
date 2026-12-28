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
use Stdnum\Global\Internal\CusipChecksum;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * CUSIP local structure and CGS character-based Double-Add-Double control.
 * Includes the documented private-placement-compatible symbol positions 6-8.
 * No issuer, CINS/PPN identity, allocation or licensing authorization is inferred.
 * Sources, rules and limitations: docs/reference/banking-and-securities.md#global-cusip-provenance.
 *
 * @link https://www.cusip.com/identifiers.html CGS identifier identities
 * @link https://experience.cusip.com/inside-the-cusip-system CGS technical guide
 * @link https://webstore.ansi.org/standards/ascx9/ansix92020r2026 ANSI X9.6-2020 (R2026) catalogue
 */
#[GlobalNumberType(kind: Kind::Security, name: 'CUSIP securities identifier', abbreviation: 'CUSIP', id: 'global.cusip')]
final readonly class Cusip implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = CusipFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidCusipException::inputTooLarge($value);
            }
            if (preg_match('/\A[A-Z0-9][A-Z0-9*@#]*\z/D', $value) !== 1) {
                throw InvalidCusipException::invalidFormat($value);
            }
            if (strlen($value) !== 9) {
                throw InvalidCusipException::invalidLength($value);
            }
            if (preg_match('/\A[A-Z0-9]{5}[A-Z0-9*@#]{3}[0-9]\z/D', $value) !== 1) {
                throw InvalidCusipException::invalidFormat($value);
            }
            if (CusipChecksum::checkDigit(substr($value, 0, 8)) !== (int) $value[8]) {
                throw InvalidCusipException::invalidChecksum($value);
            }
            $this->value = $value;
        } catch (InvalidCusipException $exception) {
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
        } catch (InvalidCusipException) {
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
        } catch (InvalidCusipException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local control evidence only, never allocation or status. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Numeric synthetic structure/control only; now is accepted and ignored. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $body = '';
        for ($position = 0; $position < 8; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return new static($body.CusipChecksum::checkDigit($body));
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

    public function getIssuerIdentifier(): string
    {
        return substr($this->value, 0, 6);
    }

    public function getIssueIdentifier(): string
    {
        return substr($this->value, 6, 2);
    }

    public function getCheckDigit(): string
    {
        return $this->value[8];
    }

    public function format(#[\SensitiveParameter] CusipFormat $format = CusipFormat::Raw): string
    {
        return match ($format) {
            CusipFormat::Raw => $this->value,
            CusipFormat::Masked => Mask::window($this->value),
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
