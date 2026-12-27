<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL;

use DateTimeImmutable;
use JsonSerializable;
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

/** Dutch educational institution code, the institutional BRIN field (docs/reference/nl.md#nl-brin-provenance). */
#[NumberType(iso: Iso::NL, kind: Kind::PublicIdentity, name: 'Dutch educational institution code', localName: 'Instellingscode', abbreviation: 'BRIN', id: 'nl.brin')]
final readonly class Brin implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = BrinFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidBrinException::inputTooLarge($value);
        }
        if (preg_match('/\A[A-Za-z0-9]+\z/D', $value) !== 1) {
            throw InvalidBrinException::invalidFormat($value);
        }
        if (strlen($value) !== 4) {
            throw InvalidBrinException::invalidLength($value);
        }
        if (preg_match('/\A[0-9]{2}[A-Z]{2}\z/D', $value) !== 1) {
            throw InvalidBrinException::invalidFormat($value);
        }
        $this->value = $value;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        // Edu-K's two fictional schools in their published acceptance-test order.
        return new static(Fake::rng($seed)->nextInt(0, 1) === 0 ? '06SS' : '10SS');
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidBrinException) {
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
        } catch (InvalidBrinException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Syntax does not corroborate registration or organizational status. */
    public static function corroboration(): array
    {
        return [];
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] BrinFormat $format = BrinFormat::Raw): string
    {
        return match ($format) {
            BrinFormat::Raw => $this->value,
            BrinFormat::Masked => Mask::window($this->value),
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
