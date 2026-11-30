<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CN;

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
 * Chinese postal code. Structural validation and lexical generation (docs/reference/cn.md#cn-postal-code-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/chnEn.pdf
 */
#[NumberType(iso: Iso::CN, kind: Kind::PostalRouting, name: 'Chinese postal code', localName: '邮政编码', id: 'cn.postal_code')]
final readonly class PostalCode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->value = NumericPostalCode::digits($value, 6, InvalidPostalCodeException::class);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%06d', Fake::rng($seed)->nextInt(0, 999_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
