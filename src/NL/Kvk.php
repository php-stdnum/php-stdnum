<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL;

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
 * Dutch Business Register number. See nl.kvk for the scope of local validation and generation.
 *
 * @see https://www.kvk.nl/over-het-handelsregister/kvk-nummer-alles-wat-je-moet-weten/
 * @see docs/reference/nl.md#nl-kvk-provenance
 */
#[NumberType(iso: Iso::NL, kind: Kind::Company, name: 'Dutch Business Register number', localName: 'KVK-nummer', abbreviation: 'KVK', id: 'nl.kvk')]
final readonly class Kvk implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = KvkFormat::class;

    /** The Chamber's fictitious NV, BV and stichting registrations in test-table order. */
    private const array TEST_REGISTRATIONS = [
        '68727720', '90004760', '68750110', '90001354', '69599068', '90000102', '90006623',
    ];

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidKvkException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidKvkException::invalidFormat($value);
        }
        if (strlen($value) !== 8) {
            throw InvalidKvkException::invalidLength($value);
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
        } catch (InvalidKvkException) {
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
        } catch (InvalidKvkException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(self::TEST_REGISTRATIONS[Fake::rng($seed)->nextInt(0, count(self::TEST_REGISTRATIONS) - 1)]);
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Kvk has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] KvkFormat $format = KvkFormat::Raw): string
    {
        return match ($format) {
            KvkFormat::Raw => $this->value(),
            KvkFormat::Masked => Mask::window($this->value()),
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
