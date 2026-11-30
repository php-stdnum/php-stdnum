<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EC;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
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
 * Ecuadorian postal code. Structural validation and lexical generation (docs/reference/ec.md#ec-codigo-postal-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/ecuEn.pdf
 */
#[NumberType(iso: Iso::EC, kind: Kind::PostalRouting, name: 'Ecuadorian postal code', localName: 'Código postal', id: 'ec.codigo_postal')]
final readonly class CodigoPostal implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 6, InvalidCodigoPostalException::class);
        $province = substr($digits, 0, 2);
        $district = substr($digits, 2, 2);
        $zone = substr($digits, 4, 2);
        $validDistrict = $province === '90'
            ? $district === '00'
            : $province >= '01' && $province <= '24' && $district !== '00';
        if (! $validDistrict || $zone === '00') {
            throw new InvalidCodigoPostalException($value, GenericInvalidReason::InvalidComponent, 'Invalid Ecuadorian postal province, district or zone.');
        }
        $this->value = $digits;
    }

    /** @return list<Corroboration> The prefix is checked against the national postal province codes. */
    public static function corroboration(): array
    {
        return [Corroboration::RegionTable];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%06d', Fake::rng($seed)->nextInt(10_101, 10_199)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
