<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EE;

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

/**
 * Estonian organisation registry-code shape: eight ASCII digits, retaining zeros.
 * The generator samples the lexical field. Competent ordinary formation/checksum
 * and universal historical leading-digit rules remain unresolved. No issuing register, legal form or
 * tax context can be inferred from this lexical envelope alone.
 * [UNSOURCED:ee-registrikood-formation-unchecked] All eight-digit shapes pass;
 * neither the personal code nor tax-register section 59 arithmetic is borrowed.
 * Sources, rules and limitations: docs/reference/ee.md#ee-registrikood-provenance.
 *
 * @link https://www.riigiteataja.ee/en/akt/503012023001 Commercial Register Act section 22
 * @link https://avaandmed.ariregister.rik.ee/en/rest-x-road/beneficial-owner RIK registryCode identity/width documentation
 * @link https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/estonia-tin.pdf Estonia jurisdiction-supplied registration-code description
 */
#[NumberType(iso: Iso::EE, kind: Kind::Company, name: 'Estonian organisation registration code', localName: 'registrikood', id: 'ee.registrikood')]
final readonly class Registrikood implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = RegistrikoodFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidRegistrikoodException::inputTooLarge($value);
            }
            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\A[0-9]+\z/D', $normalized) !== 1) {
                throw InvalidRegistrikoodException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 8) {
                throw InvalidRegistrikoodException::invalidLength($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidRegistrikoodException $exception) {
            throw $exception->forInput($value);
        }
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidRegistrikoodException) {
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
        } catch (InvalidRegistrikoodException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    public function getCode(): string
    {
        return $this->value;
    }

    /** Eight lexical positions from the RIK registry-code field. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        $rng = Fake::rng($seed);

        return new static(sprintf('%08d', $rng->nextInt(0, 99_999_999)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] RegistrikoodFormat $format = RegistrikoodFormat::Raw): string
    {
        return match ($format) {
            RegistrikoodFormat::Raw => $this->value,
            RegistrikoodFormat::Masked => Mask::window($this->value),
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
