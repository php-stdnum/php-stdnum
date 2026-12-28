<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EG;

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
 * Egyptian tax registration number (docs/reference/eg.md#eg-tn-provenance).
 *
 * @see https://portal.eta.gov.eg/sites/default/files/2024-10/e-commerce_integration_sdk_.pdf
 */
#[NumberType(iso: Iso::EG, kind: Kind::Tax, name: 'Egyptian tax registration number', localName: 'رقم التسجيل الضريبي', abbreviation: 'TRN', additionalKinds: [Kind::Company, Kind::Person, Kind::Vat], id: 'eg.tn')]
final readonly class Tn implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = TnFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidTnException::inputTooLarge($value);
        }
        $digits = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        if (ctype_digit($digits)) {
            if (strlen($digits) !== 9) {
                throw InvalidTnException::invalidLength($value);
            }
        } elseif (preg_match('/\A[0-9]{3}-[0-9]{3}-[0-9]{3}\z/D', $digits) !== 1) {
            throw InvalidTnException::invalidFormat($value);
        }
        $this->number = new SensitiveParameterValue(str_replace('-', '', $digits));
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidTnException) {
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
        } catch (InvalidTnException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** The ETA e-commerce interface’s nine-digit TRN. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static(sprintf('%04d%05d', $rng->nextInt(0, 9_999), $rng->nextInt(0, 99_999)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('رقم التسجيل الضريبي has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] TnFormat $format = TnFormat::Raw): string
    {
        return match ($format) {
            TnFormat::Raw => $this->value(),
            TnFormat::Masked => Mask::window($this->value()),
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
