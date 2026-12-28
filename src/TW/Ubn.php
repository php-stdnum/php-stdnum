<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\TW;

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
 * Ministry of Finance eight-digit business and withholding-unit number, including the 2023 extension.
 * Source and allocation boundaries: docs/reference/tw.md#tw-ubn-provenance.
 *
 * @link https://www.fia.gov.tw/singlehtml/3?cntId=c4d9cff38c8642ef8872774ee9987283
 */
#[NumberType(iso: Iso::TW, kind: Kind::Company, name: 'Taiwan unified business number', localName: '營利事業統一編號', abbreviation: 'UBN', additionalKinds: [Kind::Tax], id: 'tw.ubn')]
final readonly class Ubn implements Detectable, SensitiveIdentifier, Fakeable, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = UbnFormat::class;

    private SensitiveParameterValue $number;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidUbnException::inputTooLarge($value);
        }
        if (! ctype_digit($value)) {
            throw InvalidUbnException::invalidFormat($value);
        }
        if (strlen($value) !== 8) {
            throw InvalidUbnException::invalidLength($value);
        }
        $remainder = (self::bodySum($value) + (int) $value[7]) % 5;
        if ($remainder !== 0 && ! ($value[6] === '7' && $remainder === 4)) {
            throw InvalidUbnException::invalidChecksum($value);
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
        } catch (InvalidUbnException) {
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
        } catch (InvalidUbnException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Generate one representative check digit for each seven-digit body in the selected generation range. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $serial = Fake::rng($seed)->nextInt(100_000, 9_999_999);
        $body = str_pad((string) $serial, 7, '0', STR_PAD_LEFT);
        $digit = (5 - self::bodySum($body) % 5) % 5;

        return new static($body.$digit);
    }

    private static function bodySum(#[\SensitiveParameter] string $body): int
    {
        $sum = 0;
        foreach ([1, 2, 1, 2, 1, 2, 4] as $position => $weight) {
            $product = (int) $body[$position] * $weight;
            $sum += intdiv($product, 10) + $product % 10;
        }

        return $sum;
    }

    public function value(): string
    {
        $value = $this->number->getValue();
        if (! is_string($value)) {
            throw new LogicException('Ubn has no canonical text.');
        }

        return $value;
    }

    public function compact(): string
    {
        return $this->value();
    }

    public function format(#[\SensitiveParameter] UbnFormat $format = UbnFormat::Raw): string
    {
        return match ($format) {
            UbnFormat::Raw => $this->value(),
            UbnFormat::Masked => Mask::window($this->value()),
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
