<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CK;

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
 * Cook Islands Revenue Management Division number for individuals and entities.
 * [UNSOURCED:ck-rmd-allocation] Allocation and check-digit restrictions remain unqualified.
 * Five decimal digits under the jurisdiction submission, section II (docs/reference/ck.md#ck-rmd-provenance).
 *
 * @link https://www.mfem.gov.ck/registration
 * @link https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/cook-islands-tin.pdf
 */
#[NumberType(iso: Iso::CK, kind: Kind::Tax, name: 'Cook Islands RMD taxpayer number', localName: 'RMD number', abbreviation: 'RMD', additionalKinds: [Kind::Company, Kind::Person], id: 'ck.rmd')]
final readonly class Rmd implements Detectable, Fakeable, SensitiveIdentifier, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = RmdFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidRmdException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidRmdException::invalidFormat($value);
        }
        if (strlen($value) !== 5) {
            throw InvalidRmdException::invalidLength($value);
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
        } catch (InvalidRmdException) {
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
        } catch (InvalidRmdException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [];
    }

    /** Five positions in the Collector’s RMD field. */
    public static function fake(#[\SensitiveParameter] ?int $seed = null, #[\SensitiveParameter] ?DateTimeImmutable $now = null): static
    {
        return new static(sprintf('%05d', Fake::rng($seed)->nextInt(0, 99_999)));
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Cook Islands RMD taxpayer number has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] RmdFormat $format = RmdFormat::Raw): string
    {
        return match ($format) {
            RmdFormat::Raw => $this->value(),
            RmdFormat::Masked => Mask::window($this->value()),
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
