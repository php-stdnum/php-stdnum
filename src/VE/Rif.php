<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\VE;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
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

/** Venezuelan taxpayer registration number (docs/reference/ve.md#ve-rif-provenance).
 *
 * @see https://www.gacetaoficial.gob.ve/storage/2026/43435-2026-08-12-ORDINARIA.pdf
 */
#[NumberType(iso: Iso::VE, kind: Kind::Tax, name: 'Venezuelan taxpayer registration number', localName: 'Registro Único de Información Fiscal', abbreviation: 'RIF', additionalKinds: [Kind::Company, Kind::Person], id: 've.rif')]
final readonly class Rif implements Detectable, Fakeable, BranchFaceted, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = RifFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidRifException::inputTooLarge($value);
        }
        if (preg_match('/\A[A-Za-z](?:[0-9]+|-[0-9]{8}-[0-9])\z/D', $value) !== 1) {
            throw InvalidRifException::invalidFormat($value);
        }
        $number = strtoupper(str_replace('-', '', $value));
        if (strlen($number) !== 10) {
            throw InvalidRifException::invalidLength($value);
        }
        if (! str_contains('VEJPGC', $number[0])) {
            throw InvalidRifException::invalidComponent($value);
        }
        $this->number = new SensitiveParameterValue($number);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidRifException) {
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
        } catch (InvalidRifException $exception) {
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
        return match ($this->value()[0]) {
            'V', 'E', 'P' => [Kind::Tax, Kind::Person],
            'J' => [Kind::Tax, Kind::Company],
            default => [Kind::Tax],
        };
    }

    /** J-class legal entity with an eight-digit body and a lexical terminal digit. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static(sprintf('J%08d%d', $rng->nextInt(0, 99_999_999), $rng->nextInt(0, 9)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('RIF has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] RifFormat $format = RifFormat::Raw): string
    {
        return match ($format) {
            RifFormat::Raw => $this->value(),
            RifFormat::Masked => Mask::window($this->value()),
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
