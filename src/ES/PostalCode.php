<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\ES;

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
 * Five ASCII digits with an INE provincial prefix in 01–52.
 * See docs/reference/es.md#es-postal-code-provenance.
 *
 * @link https://www.boe.es/diario_boe/txt.php?id=BOE-A-1995-21835
 */
#[NumberType(iso: Iso::ES, kind: Kind::PostalRouting, name: 'Spanish postal code', localName: 'Código postal', abbreviation: 'CP', id: 'es.postal_code')]
final readonly class PostalCode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, width: 5, exception: InvalidPostalCodeException::class);
        $province = substr($digits, 0, 2);
        if ($province === '00' || $province > '52') {
            throw new InvalidPostalCodeException($value, GenericInvalidReason::InvalidComponent, 'The Spanish postal province must be in 01–52.');
        }
        $this->value = $digits;
    }

    /** @return list<Corroboration> The first two digits identify a member of the official province list. */
    public static function corroboration(): array
    {
        return [Corroboration::RegionTable];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('%05d', Fake::rng($seed)->nextInt(1000, 52999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
