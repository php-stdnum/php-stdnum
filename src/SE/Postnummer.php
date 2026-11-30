<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\Internal\NumericPostalCode;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stringable;

/**
 * Five ASCII digits with a nonzero initial digit, optionally grouped three plus two.
 * See docs/reference/se.md#se-postnummer-provenance.
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/sweEn.pdf
 */
#[NumberType(iso: Iso::SE, kind: Kind::PostalRouting, name: 'Swedish postal code', localName: 'Postnummer', abbreviation: 'Postnr', id: 'se.postnummer')]
final readonly class Postnummer implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, width: 5, exception: InvalidPostnummerException::class, split: 3, separator: ' ');
        if ($digits[0] === '0') {
            throw new InvalidPostnummerException($value, GenericInvalidReason::InvalidComponent, 'The Swedish postal sorting area cannot start with zero.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static((string) Fake::rng($seed)->nextInt(10000, 98999));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, split: 3, separator: ' ');
    }
}
