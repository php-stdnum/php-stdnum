<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NZ;

use DateTimeImmutable;
use JsonSerializable;
use LogicException;
use SensitiveParameterValue;
use Stdnum\Algorithm\Weighted;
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
 * New Zealand Inland Revenue number (docs/reference/nz.md#nz-ird-provenance).
 *
 * @link https://www.ird.govt.nz/updates/news-folder/2026/increase-to-ird-number-validation-upper-limit
 */
#[NumberType(iso: Iso::NZ, kind: Kind::Tax, name: 'New Zealand Inland Revenue number', abbreviation: 'IRD', additionalKinds: [Kind::Person, Kind::Company], id: 'nz.ird')]
final readonly class Ird implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = IrdFormat::class;

    /** Inland Revenue's four fictional developer cases in nz.ird, in table order. */
    private const array TEST_NUMBERS = ['048125360', '048125379', '048125387', '048125395'];

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidIrdException::inputTooLarge($value);
        }
        if (preg_match('/\A(?:[0-9]+|[0-9]{2,3}-[0-9]{3}-[0-9]{3})\z/D', $value) !== 1) {
            throw InvalidIrdException::invalidFormat($value);
        }
        $digits = str_replace('-', '', $value);
        if (strlen($digits) !== 8 && strlen($digits) !== 9) {
            throw InvalidIrdException::invalidLength($value);
        }
        $canonical = str_pad($digits, 9, '0', STR_PAD_LEFT);
        $number = (int) $canonical;
        if ($number < 10_000_000 || $number > 200_000_000) {
            throw InvalidIrdException::invalidComponent($value);
        }
        $check = (11 - Weighted::sum($canonical, [3, 2, 7, 6, 5, 4, 3, 2]) % 11) % 11;
        if ($check === 10) {
            $check = (11 - Weighted::sum($canonical, [7, 4, 3, 2, 5, 2, 7, 6]) % 11) % 11;
        }
        if ($check !== (int) $canonical[8]) {
            throw InvalidIrdException::invalidChecksum($value);
        }
        $this->number = new SensitiveParameterValue($canonical);
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidIrdException) {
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
        } catch (InvalidIrdException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(self::TEST_NUMBERS[Fake::rng($seed)->nextInt(0, 3)]);
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('IRD has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] IrdFormat $format = IrdFormat::Raw): string
    {
        return match ($format) {
            IrdFormat::Raw => $this->value(),
            IrdFormat::Masked => Mask::window($this->value()),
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
