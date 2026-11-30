<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\KZ;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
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
use Stdnum\Support\InputBound;
use Stringable;

/** @see docs/reference/kz.md#kz-postcode-provenance */
#[NumberType(iso: Iso::KZ, kind: Kind::PostalRouting, name: 'Kazakhstani postcode', localName: 'Почтовый индекс', id: 'kz.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const INVALID_FORMAT = 'Kazakhstani postcode requires six ASCII digits or a seven-character property code in LDDLDLD order.';

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        $upper = strtoupper($value);
        if (preg_match('/\A[A-Z0-9]+\z/D', $upper) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, self::INVALID_FORMAT);
        }
        if (! in_array(strlen($upper), [6, 7], true)) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'Kazakhstani postcode requires six digits or seven characters.');
        }
        if (preg_match('/\A(?:[0-9]{6}|[A-Z][0-9]{2}[A-Z][0-9][A-Z][0-9])\z/D', $upper) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, self::INVALID_FORMAT);
        }
        $this->value = $upper;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $block = sprintf('%02d', $rng->nextInt(0, 99));
        $firstLetter = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'[$rng->nextInt(0, 25)];
        $firstDigit = $rng->nextInt(0, 9);
        $secondLetter = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'[$rng->nextInt(0, 25)];
        $secondDigit = $rng->nextInt(0, 9);

        return new static('Z'.$block.$firstLetter.$firstDigit.$secondLetter.$secondDigit);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
