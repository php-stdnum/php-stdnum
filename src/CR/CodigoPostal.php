<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CR;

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
 * Costa Rican postal code. Structural validation and lexical generation (docs/reference/cr.md#cr-codigo-postal-provenance).
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/criEn.pdf
 */
#[NumberType(iso: Iso::CR, kind: Kind::PostalRouting, name: 'Costa Rican postal code', localName: 'Código postal', id: 'cr.codigo_postal')]
final readonly class CodigoPostal implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 5, InvalidCodigoPostalException::class);
        if ($digits[0] < '1' || $digits[0] > '7') {
            throw new InvalidCodigoPostalException($value, GenericInvalidReason::InvalidComponent, 'The postal province must be in 1–7.');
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
        return new static(sprintf('%05d', Fake::rng($seed)->nextInt(10_101, 10_199)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
