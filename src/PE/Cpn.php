<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PE;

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

/** @see docs/reference/pe.md#pe-cpn-provenance */
#[NumberType(iso: Iso::PE, kind: Kind::PostalRouting, name: 'Peruvian national postal code', localName: 'Código Postal Nacional', abbreviation: 'CPN', id: 'pe.cpn')]
final readonly class Cpn implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 5, InvalidCpnException::class);
        $department = substr($digits, 0, 2);
        if ($department === '00' || $department > '25' || $digits[2] === '9') {
            throw new InvalidCpnException($value, GenericInvalidReason::InvalidComponent, 'Peruvian CPN requires a department in 01–25 and a routing zone in 0–8.');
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
        $rng = Fake::rng($seed);

        return new static(sprintf('%02d%03d', $rng->nextInt(1, 25), $rng->nextInt(0, 899)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
