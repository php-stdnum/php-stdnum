<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\XK;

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
 * Kosovo postcode. Structural validation and four published office examples (docs/reference/xk.md#xk-postcode-provenance).
 *
 * @link https://postakosoves.com/en/orari-dhe-kodet-postare/orari/
 */
#[NumberType(iso: Iso::XK, kind: Kind::PostalRouting, name: 'Kosovo postcode', localName: 'Kodi postar', id: 'xk.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const array OFFICE_EXAMPLES = ['10010', '20010', '50010', '70050'];

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->value = NumericPostalCode::digits($value, 5, InvalidPostcodeException::class);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(self::OFFICE_EXAMPLES[Fake::rng($seed)->nextInt(0, count(self::OFFICE_EXAMPLES) - 1)]);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
