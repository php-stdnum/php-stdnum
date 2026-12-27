<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO;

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
 * Romanian passport numbers in the qualified eight/nine-digit representation.
 * Format only; complete historical and document-class coverage is unqualified.
 * [CORROBORATED:ro-passport-numeric-envelope] DGP's nine-digit illustration and
 * Microsoft's eight/nine-digit detection syntax do not establish issuing law.
 * [UNSOURCED:ro-passport-allocation] No allocation or national checksum rule.
 * The ICAO document-number control is separate, never appended or stripped.
 * Sources, rules and limitations: docs/reference/ro.md#ro-passport-qualification.
 *
 * @link https://pasapoarte.mai.gov.ro/wp-content/uploads/2022/04/Manual_PersonalizareDocumenteCalatorie_Extras.pdf DGP 2019, printed page 17: number 050000028 and separate MRZ control 9
 * @link https://learn.microsoft.com/en-us/purview/sit-defn-romania-passport-number Independent DLP representation, not issuer allocation
 */
#[NumberType(iso: Iso::RO, kind: Kind::Document, name: 'Romanian passport number (qualified numeric representation)', abbreviation: 'Passport', additionalKinds: [Kind::Person], id: 'ro.passport')]
final readonly class Passport implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = PassportFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPassportException::inputTooLarge($value);
        }
        if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            throw InvalidPassportException::invalidFormat($value);
        }
        if (! in_array(strlen($value), [8, 9], true)) {
            throw InvalidPassportException::invalidLength($value);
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
        } catch (InvalidPassportException) {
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
        } catch (InvalidPassportException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Format only; no national checksum is asserted. */
    public static function corroboration(): array
    {
        return [];
    }

    /** Synthetic nine-digit text, with no nonassignment or fictional-holder guarantee. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $value = '';
        for ($position = 0; $position < 9; $position++) {
            $value .= $rng->nextInt(0, 9);
        }

        return new static($value);
    }

    /** Explicit sensitive disclosure of the original eight or nine digits. */
    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Romanian passport number has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] PassportFormat $format = PassportFormat::Raw): string
    {
        return match ($format) {
            PassportFormat::Raw => $this->value(),
            PassportFormat::Masked => Mask::window($this->value()),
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
