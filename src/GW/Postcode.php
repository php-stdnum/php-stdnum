<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GW;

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
 * Guinea-Bissau postcode. Structural validation and four published office examples (docs/reference/gw.md#gw-postcode-source-blocker).
 *
 * @link https://ecodob.ecowas.int/govt_postal_branches?cid_c1=8
 */
#[NumberType(iso: Iso::GW, kind: Kind::PostalRouting, name: 'Guinea-Bissau postcode', localName: 'Código postal', id: 'gw.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->value = NumericPostalCode::digits($value, 4, InvalidPostcodeException::class);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $offices = ['1000', '5000', '6000', '9100'];
        $index = Fake::rng($seed)->nextInt(0, count($offices) - 1);

        return new static($offices[$index]);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
