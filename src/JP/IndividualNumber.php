<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\JP;

use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Algorithm\Weighted;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/** Japanese Individual Number (docs/reference/jp.md#jp-individual-number-provenance). */
#[NumberType(iso: Iso::JP, kind: Kind::Person, name: 'Japanese Individual Number', localName: '個人番号', abbreviation: 'My Number', additionalKinds: [Kind::Tax], id: 'jp.individual_number')]
final readonly class IndividualNumber implements Detectable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = IndividualNumberFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidIndividualNumberException::inputTooLarge($value);
        }
        if (preg_match('/\A[0-9]{4} [0-9]{4} [0-9]{4}\z/D', $value) === 1) {
            $value = str_replace(' ', '', $value);
        }
        if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            throw InvalidIndividualNumberException::invalidFormat($value);
        }
        if (strlen($value) !== 12) {
            throw InvalidIndividualNumberException::invalidLength($value);
        }
        $remainder = Weighted::sum($value, [6, 5, 4, 3, 2, 7, 6, 5, 4, 3, 2]) % 11;
        $control = $remainder <= 1 ? 0 : 11 - $remainder;
        if ((int) $value[11] !== $control) {
            throw InvalidIndividualNumberException::invalidChecksum($value);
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
        } catch (InvalidIndividualNumberException) {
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
        } catch (InvalidIndividualNumberException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('My Number has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] IndividualNumberFormat $format = IndividualNumberFormat::Raw): string
    {
        return match ($format) {
            IndividualNumberFormat::Raw => $this->value(),
            IndividualNumberFormat::Masked => Mask::window($this->value()),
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
