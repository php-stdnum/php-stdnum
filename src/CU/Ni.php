<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CU;

use DateTimeImmutable;
use InvalidArgumentException;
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
 * Cuban permanent identity number, ordinary eleven-digit field (docs/reference/cu.md#cu-ni-provenance).
 *
 * [CORROBORATED:cu-ni-width] The consular field and the historical DIIE account describe eleven digits.
 * [UNSOURCED:cu-ni-components] The statutory exceptions do not supply an all-period control or date rule.
 *
 * @see https://www.gacetaoficial.gob.cu/sites/default/files/goc-2026-o26.pdf
 */
#[NumberType(iso: Iso::CU, kind: Kind::Person, name: 'Cuban permanent identity number', localName: 'Número de identidad permanente', additionalKinds: [Kind::Tax], id: 'cu.ni')]
final readonly class Ni implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = NiFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidNiException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidNiException::invalidFormat($value);
        }
        if (strlen($value) !== 11) {
            throw InvalidNiException::invalidLength($value);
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
        } catch (InvalidNiException) {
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
        } catch (InvalidNiException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /**
     * February 2004 birth with century marker 6 and an opaque final digit.
     *
     * @throws InvalidArgumentException unless the reference day is between 2004-02-01 and 9999-12-31.
     */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $today = Fake::today($now);
        if ($today < new DateTimeImmutable('2004-02-01 UTC')) {
            throw new InvalidArgumentException('The synthetic date range begins on 2004-02-01.');
        }
        $lastDay = (int) min($today, new DateTimeImmutable('2004-02-29 UTC'))->format('j');
        $rng = Fake::rng($seed);

        return new static(sprintf('0402%02d6%02d0%d', $rng->nextInt(1, $lastDay), $rng->nextInt(0, 99), $rng->nextInt(0, 9)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Número de identidad has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] NiFormat $format = NiFormat::Raw): string
    {
        return match ($format) {
            NiFormat::Raw => $this->value(),
            NiFormat::Masked => Mask::window($this->value()),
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
