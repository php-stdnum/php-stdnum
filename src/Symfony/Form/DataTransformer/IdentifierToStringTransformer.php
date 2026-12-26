<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\Form\DataTransformer;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use ReflectionMethod;
use ReflectionNamedType;
use Stdnum\Contract\Validator;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\InputTypeException;
use Stdnum\Integration\ReasonCode;
use Stdnum\InvalidNumberException;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use UnitEnum;

/**
 * One immutable selector/policy per field; no submitted data is retained.
 *
 * @implements DataTransformerInterface<Validator|null, string>
 */
final readonly class IdentifierToStringTransformer implements DataTransformerInterface
{
    private IdentifierCodec $codec;

    /** @var (Closure(Validator): string)|null */
    private ?Closure $formatter;

    /**
     * @param array<string, mixed> $options Native named parser options.
     * @throws InvalidArgumentException for an unknown type, a wrong parser option or a format that cannot be edited.
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public function __construct(
        string $type,
        #[\SensitiveParameter] array $options = [],
        ?DateTimeImmutable $now = null,
        ?UnitEnum $format = null,
    ) {
        $this->codec = new IdentifierCodec($type, $options, $now);
        if ($format === null) {
            $this->formatter = null;

            return;
        }
        $method = new ReflectionMethod($this->codec->class, 'format');
        $nativeType = ($method->getParameters()[0] ?? null)?->getType();
        if (! $nativeType instanceof ReflectionNamedType || $format::class !== $nativeType->getName() || ! in_array($format->name, ['Raw', 'Separated'], true)) {
            throw new InvalidArgumentException('Editable identifier formats must be native non-masking Raw or Separated cases.');
        }
        $this->formatter = static function (#[\SensitiveParameter] Validator $value) use ($method, $format): string {
            $nativeFormatter = $method->getClosure($value);
            $formatted = $nativeFormatter($format);
            if (! is_string($formatted)) {
                throw new LogicException('The native identifier formatter must return text.');
            }

            return $formatted;
        };
    }

    /**
     * Symfony passes the model value; only null or the exact selected object is accepted.
     *
     * @param mixed $value
     */
    public function transform(#[\SensitiveParameter] mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (! is_object($value)) {
            throw $this->failure('model_to_view', 'invalid_type');
        }
        if ($value::class !== $this->codec->class || ! $value instanceof Validator) {
            try {
                $this->codec->parse($value);
            } catch (InputTypeException $exception) {
                throw $this->failure('model_to_view', $exception->reason);
            }
            throw new LogicException('The selected identifier object has an incompatible contract.');
        }

        // An immutable native object is already validated. In particular this
        // rendering step must not reparse a successfully submitted identifier.
        return $this->formatter === null ? $value->compact() : ($this->formatter)($value);
    }

    /**
     * Optional emptiness is null; host constraints own server requiredness.
     *
     * @param mixed $value
     */
    public function reverseTransform(#[\SensitiveParameter] mixed $value): ?Validator
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value)) {
            throw $this->failure('view_to_model', 'invalid_type');
        }
        try {
            return $this->codec->parse($value);
        } catch (InvalidNumberException $exception) {
            throw $this->failure('view_to_model', ReasonCode::for($exception->reason));
        } catch (InputTypeException $exception) {
            throw $this->failure('view_to_model', $exception->reason);
        }
    }

    private function failure(string $direction, string $reason): TransformationFailedException
    {
        return new TransformationFailedException('Identifier '.$this->codec->id.' '.$direction.' failed ('.$reason.').');
    }
}
