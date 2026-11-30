<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\ET;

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
 * Ethiopian locality postcode for international postal addresses (docs/reference/et.md#et-postcode-source-blocker).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/ethEn.pdf
 * @link https://www.parcelforce.com/worldwide-directory/ethiopia
 */
#[NumberType(iso: Iso::ET, kind: Kind::PostalRouting, name: 'Ethiopian postcode', id: 'et.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const array LOCALITY_EXAMPLES = ['1000', '1150', '3000', '3020'];

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->value = NumericPostalCode::digits($value, 4, InvalidPostcodeException::class);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(self::LOCALITY_EXAMPLES[Fake::rng($seed)->nextInt(0, count(self::LOCALITY_EXAMPLES) - 1)]);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
