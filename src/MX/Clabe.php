<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MX;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\MX\Internal\ClabeChecksum;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Eighteen-digit Mexican CLABE structure and control, retaining every zero.
 * Institution and plaza/product fields are opaque codes, without directory or
 * holder lookup. Local validity establishes no account existence or eligibility.
 * Sources, rules and limitations: docs/reference/mx.md#mx-clabe-provenance.
 *
 * @link https://www.banxico.org.mx/footer-es/preguntas-frecuentes-dudas-ba.html Banking CLABE identity and structure
 * @link https://www.abm.org.mx/preguntas-frecuentes/index.htm Banking institution/plaza/account/control fields
 * @link https://www.banxico.org.mx/marco-normativo/normativa-emitida-por-el-banco-de-mexico/circular-12-2018/%7BA6023AE0-8135-44ED-04DA-2068117ED5FD%7D.pdf IFPE structure and Annex 4 CLABE control
 */
#[NumberType(iso: Iso::MX, kind: Kind::Bank, name: 'Mexican CLABE', localName: 'Clave Bancaria Estandarizada', abbreviation: 'CLABE', id: 'mx.clabe')]
final readonly class Clabe implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = ClabeFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidClabeException::inputTooLarge($value);
            }
            if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
                throw InvalidClabeException::invalidFormat($value);
            }
            if (strlen($value) !== 18) {
                throw InvalidClabeException::invalidLength($value);
            }
            if (ClabeChecksum::checkDigit(substr($value, 0, 17)) !== (int) $value[17]) {
                throw InvalidClabeException::invalidChecksum($value);
            }
            $this->value = $value;
        } catch (InvalidClabeException $exception) {
            throw $exception->forInput($value);
        }
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidClabeException) {
            return null;
        }
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return self::tryParse($value) !== null;
    }

    public static function check(#[\SensitiveParameter] string $value): ?InvalidReason
    {
        try {
            new self($value);

            return null;
        } catch (InvalidClabeException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local checksum evidence, without account or holder attribution. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /**
     * Seventeen local decimal draws and a control: synthetic structure only.
     * No allocation, nonassignment, uniqueness or payment eligibility promise.
     * now is accepted for the common Faker contract and ignored.
     */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $body = '';
        for ($position = 0; $position < 17; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return new static($body.ClabeChecksum::checkDigit($body));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function getBody(): string
    {
        return substr($this->value, 0, 17);
    }

    public function getInstitutionCode(): string
    {
        return substr($this->value, 0, 3);
    }

    /** Banking plaza or IFPE product code; the digits do not identify which. */
    public function getPlazaOrProductCode(): string
    {
        return substr($this->value, 3, 3);
    }

    public function getAccountReference(): string
    {
        return substr($this->value, 6, 11);
    }

    public function getCheckDigit(): string
    {
        return $this->value[17];
    }

    public function format(#[\SensitiveParameter] ClabeFormat $format = ClabeFormat::Raw): string
    {
        return match ($format) {
            ClabeFormat::Raw => $this->value,
            ClabeFormat::Masked => Mask::window($this->value),
        };
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
