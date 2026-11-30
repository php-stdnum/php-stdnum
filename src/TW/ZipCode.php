<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\TW;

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
 * Taiwan postal code. Structural validation and lexical generation (docs/reference/tw.md#tw-zip-code-provenance).
 *
 * @link https://www.post.gov.tw/post/internet/U_english2/index.jsp?ID=3509010116&PreRowDatas=10&faq_kind_sn=226&lang=ENGLISH&topage=1
 */
#[NumberType(iso: Iso::TW, kind: Kind::PostalRouting, name: 'Taiwan postal code', localName: '郵遞區號', id: 'tw.zip_code')]
final readonly class ZipCode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->value = NumericPostalCode::digits($value, 6, InvalidZipCodeException::class, split: 3);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%06d', Fake::rng($seed)->nextInt(100_000, 999_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, split: 3);
    }
}
