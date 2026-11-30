<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MZ;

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
 * Mozambican postal addressing code (2019 six-digit edition). Structural validation and lexical generation (docs/reference/mz.md#mz-cep-provenance).
 *
 * @link https://www.incm.gov.mz/2019/07/24/disponivel-primeiro-codigo-postal-de-mocambique-independente/
 */
#[NumberType(iso: Iso::MZ, kind: Kind::PostalRouting, name: 'Mozambican postal addressing code (2019 six-digit edition)', localName: 'Código de Endereçamento Postal', abbreviation: 'CEP', id: 'mz.cep')]
final readonly class Cep implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 6, InvalidCepException::class, 4);
        $province = substr($digits, 0, 2);
        if ($province === '00' || $province > '11') {
            throw new InvalidCepException($value, GenericInvalidReason::InvalidComponent, 'The 2019 Mozambican CEP requires a province code in 01–11.');
        }
        $this->value = $digits;
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::RegionTable];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('0102%02d', Fake::rng($seed)->nextInt(1, 11)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, 4);
    }
}
