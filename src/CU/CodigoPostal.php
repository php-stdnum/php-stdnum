<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CU;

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

/** @see docs/reference/cu.md#cu-codigo-postal-provenance */
#[NumberType(iso: Iso::CU, kind: Kind::PostalRouting, name: 'Cuban postcode', localName: 'Código Postal Cubano', id: 'cu.codigo_postal')]
final readonly class CodigoPostal implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (preg_match('/\ACP [0-9]{5}\z/iD', $value) === 1) {
            $this->value = substr($value, 3);

            return;
        }
        $this->value = NumericPostalCode::digits($value, 5, InvalidCodigoPostalException::class);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%05d', Fake::rng($seed)->nextInt(10_000, 19_999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return $format === PostalFormat::Separated ? 'CP '.$this->value : NumericPostalCode::format($this->value, $format);
    }
}
