<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT;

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
 * Italian postal routing code. Structural validation and lexical generation (docs/reference/it.md#it-cap-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/itaEn.pdf
 */
#[NumberType(iso: Iso::IT, kind: Kind::PostalRouting, name: 'Italian postal routing code', localName: 'Codice di avviamento postale', abbreviation: 'CAP', id: 'it.cap')]
final readonly class Cap implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 5, InvalidCapException::class);
        if (! str_contains('01589', $digits[2])) {
            throw new InvalidCapException($value, GenericInvalidReason::InvalidComponent, 'Italian CAP requires 0, 1, 5, 8 or 9 in the third position.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $areaAndProvince = $rng->nextInt(0, 99);
        $locality = '01589'[$rng->nextInt(0, 4)];
        $deliveryArea = $rng->nextInt(0, 99);

        return new static(sprintf('%02d%s%02d', $areaAndProvince, $locality, $deliveryArea));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
