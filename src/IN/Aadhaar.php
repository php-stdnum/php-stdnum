<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IN;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Algorithm\Verhoeff;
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
 * UIDAI's individual Aadhaar number. The last digit is a Verhoeff check.
 * [CORROBORATED:in-aadhaar-initial-digit] Tamil Nadu IT documents the initial 2–9 range.
 * Source qualification and the exact test-only Faker domain are in in.aadhaar.
 */
#[NumberType(iso: Iso::IN, kind: Kind::Person, name: 'Indian Aadhaar number', localName: 'Aadhaar', abbreviation: 'UID', id: 'in.aadhaar')]
final readonly class Aadhaar implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = AadhaarFormat::class;

    /** UIDAI's five public test UIDs, in order: https://uidai.gov.in/en/data-and-download */
    private const TEST_UIDS = ['999941057058', '999971658847', '999933119405', '999955183433', '999990501894'];

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidAadhaarException::inputTooLarge($value);
        }
        if (preg_match('/\A[0-9]{4}([ -])[0-9]{4}\1[0-9]{4}\z/', $value) === 1) {
            $value = str_replace([' ', '-'], '', $value);
        }
        if (! ctype_digit($value)) {
            throw InvalidAadhaarException::invalidFormat($value);
        }
        if (strlen($value) !== 12) {
            throw InvalidAadhaarException::invalidLength($value);
        }
        if ($value[0] === '0' || $value[0] === '1') {
            throw InvalidAadhaarException::invalidComponent($value);
        }
        if (! Verhoeff::isValid($value)) {
            throw InvalidAadhaarException::invalidChecksum($value);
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
        } catch (InvalidAadhaarException) {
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
        } catch (InvalidAadhaarException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> The check validates arithmetic only. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Select one published UIDAI test UID for offline testing. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(self::TEST_UIDS[Fake::rng($seed)->nextInt(0, count(self::TEST_UIDS) - 1)]);
    }

    /** Explicit disclosure of the canonical identifier. */
    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Indian Aadhaar has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] AadhaarFormat $format = AadhaarFormat::Raw): string
    {
        return match ($format) {
            AadhaarFormat::Raw => $this->value(),
            AadhaarFormat::Masked => Mask::window($this->value()),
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
