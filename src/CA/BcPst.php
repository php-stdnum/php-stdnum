<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Attribute\NumberType;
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
 * British Columbia provincial sales tax registration number under the 2013 scheme (docs/reference/ca.md#ca-bc-pst-provenance).
 *
 * @see https://www2.gov.bc.ca/gov/content/taxes/sales-taxes/pst/register
 */
#[NumberType(iso: Iso::CA, kind: Kind::Tax, name: 'British Columbia provincial sales tax registration number', abbreviation: 'PST', id: 'ca.bc_pst')]
final readonly class BcPst implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = BcPstFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidBcPstException::inputTooLarge($value);
        }
        if (preg_match('/\APST(?:[0-9]{8}|-[0-9]{4}-[0-9]{4})\z/D', $value) !== 1) {
            if (preg_match('/\APST[0-9]+\z/D', $value) === 1) {
                throw InvalidBcPstException::invalidLength($value);
            }
            throw InvalidBcPstException::invalidFormat($value);
        }
        $this->number = new SensitiveParameterValue(str_replace('-', '', $value));
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidBcPstException) {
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
        } catch (InvalidBcPstException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** British Columbia's reinstated PST account format (docs/reference/ca.md#ca-bc-pst-provenance). */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        return new static(sprintf('PST%08d', Fake::rng($seed)->nextInt(0, 99_999_999)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('BC PST has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] BcPstFormat $format = BcPstFormat::Raw): string
    {
        return match ($format) {
            BcPstFormat::Raw => $this->value(),
            BcPstFormat::Separated => 'PST-'.substr($this->value(), 3, 4).'-'.substr($this->value(), 7),
            BcPstFormat::Masked => Mask::window($this->value()),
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
