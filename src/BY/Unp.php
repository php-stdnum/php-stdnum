<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BY;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Algorithm\Weighted;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\BranchFaceted;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Belarusian taxpayer account number (docs/reference/by.md#by-unp-provenance).
 *
 * @see https://nalog.gov.by/international/legal/
 */
#[NumberType(iso: Iso::BY, kind: Kind::Tax, name: 'Belarusian taxpayer account number', localName: 'Учетный номер плательщика', abbreviation: 'УНП', additionalKinds: [Kind::Company, Kind::Person], id: 'by.unp')]
final readonly class Unp implements Detectable, Fakeable, BranchFaceted, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = UnpFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidUnpException::inputTooLarge($value);
        }
        if (preg_match('/\A[A-Z0-9]+\z/D', $value) !== 1) {
            throw InvalidUnpException::invalidFormat($value);
        }
        if (strlen($value) !== 9) {
            throw InvalidUnpException::invalidLength($value);
        }
        if (preg_match('/\A(?:[0-9]{2}|[A-Z]{2})[0-9]{7}\z/D', $value) !== 1) {
            throw InvalidUnpException::invalidFormat($value);
        }
        $this->number = new SensitiveParameterValue($value);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidUnpException) {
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
        } catch (InvalidUnpException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** @return list<Kind> */
    public function kinds(): array
    {
        return ctype_digit($this->value())
            ? [Kind::Tax, Kind::Company, Kind::Person]
            : [Kind::Tax, Kind::Person];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $body = (string) Fake::rng($seed)->nextInt(10_000_000, 18_999_999);
        if (self::historicalControl($body) === 10) {
            // Stay in the same ten-serial block. A one-place move changes the residue by three.
            $body = (string) ((int) $body + ($body[7] === '9' ? -1 : 1));
        }

        return new static($body.self::historicalControl($body));
    }

    private static function historicalControl(#[\SensitiveParameter] string $body): int
    {
        return Weighted::sum($body, [29, 23, 19, 17, 13, 7, 5, 3]) % 11;
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('UNP has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] UnpFormat $format = UnpFormat::Raw): string
    {
        return match ($format) {
            UnpFormat::Raw => $this->value(),
            UnpFormat::Masked => Mask::window($this->value()),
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

    /** @return array<never, never> */
    public function __debugInfo(): array
    {
        return [];
    }
}
