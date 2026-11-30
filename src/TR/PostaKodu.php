<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\TR;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\Internal\NumericPostalCode;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stringable;

/**
 * Turkish postcode. Structural validation and lexical generation (docs/reference/tr.md#tr-posta-kodu-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/turEn.pdf
 */
#[NumberType(iso: Iso::TR, kind: Kind::PostalRouting, name: 'Turkish postcode', localName: 'Posta kodu', id: 'tr.posta_kodu')]
final readonly class PostaKodu implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->value = NumericPostalCode::digits($value, 5, InvalidPostaKoduException::class);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%05d', Fake::rng($seed)->nextInt(6_000, 6_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
