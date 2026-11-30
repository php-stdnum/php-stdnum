<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\HU;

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
 * Hungarian postcode. Structural validation and lexical generation (docs/reference/hu.md#hu-iranyitoszam-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/hunEn.pdf
 */
#[NumberType(iso: Iso::HU, kind: Kind::PostalRouting, name: 'Hungarian postcode', localName: 'Irányítószám', id: 'hu.iranyitoszam')]
final readonly class Iranyitoszam implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 4, InvalidIranyitoszamException::class);
        if ($digits[0] === '0') {
            throw new InvalidIranyitoszamException($value, GenericInvalidReason::InvalidComponent, 'Hungarian postcodes start with a district digit from 1 to 9.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%04d', Fake::rng($seed)->nextInt(1_000, 9_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
