<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PT;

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
 * Portuguese postal routing code. Structural validation and lexical generation (docs/reference/pt.md#pt-codigo-postal-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/prtEn.pdf
 */
#[NumberType(iso: Iso::PT, kind: Kind::PostalRouting, name: 'Portuguese postal routing code', localName: 'Código postal', id: 'pt.codigo_postal')]
final readonly class CodigoPostal implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 7, InvalidCodigoPostalException::class, split: 4);
        if ($digits[0] === '0') {
            throw new InvalidCodigoPostalException($value, GenericInvalidReason::InvalidComponent, 'Portuguese postal code requires a region from 1 to 9.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%07d', Fake::rng($seed)->nextInt(1_000_000, 9_999_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, split: 4);
    }
}
