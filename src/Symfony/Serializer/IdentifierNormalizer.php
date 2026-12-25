<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\Serializer;

use InvalidArgumentException;
use ReflectionMethod;
use ReflectionNamedType;
use Stdnum\Contract\Validator;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Integration\PresentationException;
use Stdnum\Integration\ReasonCode;
use Stdnum\InvalidNumberException;
use Stdnum\Registry\Registry;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use UnitEnum;

/** Opt-in scalar presentation for exact registered classes; never getter traversal. */
final readonly class IdentifierNormalizer implements DenormalizerInterface, NormalizerInterface
{
    public const REPRESENTATION = 'stdnum_representation';

    public const TYPE = 'stdnum_type';

    public const OPTIONS = 'stdnum_options';

    public function __construct(
        private IdentifierPresenter $presenter = new IdentifierPresenter(),
        #[\SensitiveParameter] private ?TranslatorInterface $translator = null,
        #[\SensitiveParameter] private string $defaultRepresentation = 'canonical',
    ) {
        if (! in_array($defaultRepresentation, ['masked', 'canonical'], true)) {
            throw $this->configuration('unsupported_representation');
        }
    }

    /** @param array<array-key, mixed> $context The host context can carry request data. */
    public function normalize(#[\SensitiveParameter] mixed $data, ?string $format = null, #[\SensitiveParameter] array $context = []): string
    {
        if (! is_object($data) || ! $this->registered($data::class)) {
            throw $this->configuration('invalid_target');
        }
        [$codec, $representation] = $this->context($data::class, $context, false);
        try {
            return $this->presenter->present($data, $representation);
        } catch (PresentationException $exception) {
            throw $this->failure($codec->id, $exception->reason);
        } catch (InvalidArgumentException) {
            throw $this->configuration('unsupported_representation', $codec->id);
        }
    }

    /**
     * Support depends only on exact class membership, never context or object state.
     *
     * @param array<array-key, mixed> $context
     */
    public function supportsNormalization(#[\SensitiveParameter] mixed $data, ?string $format = null, #[\SensitiveParameter] array $context = []): bool
    {
        return is_object($data) && $this->registered($data::class);
    }

    /** @param array<array-key, mixed> $context */
    public function denormalize(#[\SensitiveParameter] mixed $data, #[\SensitiveParameter] string $type, ?string $format = null, #[\SensitiveParameter] array $context = []): Validator
    {
        if (! $this->registered($type)) {
            throw $this->configuration('invalid_target');
        }
        [$codec] = $this->context($type, $context, true);
        try {
            return $codec->parse($data);
        } catch (InvalidNumberException $exception) {
            throw $this->failure($codec->id, ReasonCode::for($exception->reason), $context, $codec->class);
        } catch (InputTypeException $exception) {
            throw $this->failure($codec->id, $exception->reason, $context, $codec->class);
        }
    }

    /**
     * The data may be invalid: support must still route it to safe rejection.
     *
     * @param array<array-key, mixed> $context
     */
    public function supportsDenormalization(#[\SensitiveParameter] mixed $data, #[\SensitiveParameter] string $type, ?string $format = null, #[\SensitiveParameter] array $context = []): bool
    {
        return $this->registered($type);
    }

    /** @return array<class-string, true> */
    public function getSupportedTypes(?string $format): array
    {
        return array_fill_keys(array_column(Registry::all(), 'class'), true);
    }

    /** @return array{default_representation: string} */
    public function __debugInfo(): array
    {
        return ['default_representation' => $this->defaultRepresentation];
    }

    private function registered(#[\SensitiveParameter] string $type): bool
    {
        // The lookup compares names. It does not call class_exists or an autoloader for
        // the supplied target, including when it is an unrelated application type.
        try {
            Registry::idFor($type);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $context
     * @return array{IdentifierCodec, string|UnitEnum}
     */
    private function context(#[\SensitiveParameter] string $type, #[\SensitiveParameter] array $context, bool $denormalizing): array
    {
        $id = Registry::idFor($type);
        foreach ($context as $key => $value) {
            if (! is_string($key)) {
                throw $this->configuration('invalid_context', $id);
            }
            if (str_starts_with($key, 'stdnum_') && ! in_array($key, [self::REPRESENTATION, self::TYPE, self::OPTIONS], true)) {
                throw $this->configuration('invalid_context', $id);
            }
        }
        if (array_key_exists(self::TYPE, $context)) {
            if (! is_string($context[self::TYPE])) {
                throw $this->configuration('invalid_target', $id);
            }
            try {
                $confirmed = Registry::resolve($context[self::TYPE]);
            } catch (InvalidArgumentException) {
                throw $this->configuration('invalid_target', $id);
            }
            if ($confirmed['class'] !== $type) {
                throw $this->configuration('invalid_target', $id);
            }
        }
        $options = $context[self::OPTIONS] ?? [];
        if (! is_array($options) || (array_key_exists(self::OPTIONS, $context) && $context[self::OPTIONS] === null)) {
            throw $this->configuration('invalid_context', $id);
        }
        try {
            $codec = new IdentifierCodec($type, $options);
        } catch (InvalidArgumentException) {
            throw $this->configuration('invalid_context', $id);
        }
        $representation = array_key_exists(self::REPRESENTATION, $context) ? $context[self::REPRESENTATION] : $this->defaultRepresentation;
        if (! is_string($representation) && ! $representation instanceof UnitEnum) {
            throw $this->configuration('unsupported_representation', $id);
        }
        if ($denormalizing && array_key_exists(self::REPRESENTATION, $context)) {
            $native = (new ReflectionMethod($codec->class, 'format'))->getParameters()[0]->getType();
            $allowed = ['canonical'];
            if ($native instanceof ReflectionNamedType) {
                $enum = $native->getName();
                if (is_a($enum, UnitEnum::class, true)) {
                    foreach ($enum::cases() as $case) {
                        if ($case->name !== 'Masked') {
                            $allowed[] = strtolower($case->name);
                        }
                    }
                }
            }
            $selection = $representation instanceof UnitEnum ? strtolower($representation->name) : $representation;
            if (! in_array($selection, $allowed, true)
                || ($representation instanceof UnitEnum && (! $native instanceof ReflectionNamedType || $native->getName() !== $representation::class))) {
                throw $this->configuration('unsupported_representation', $id);
            }
        }

        return [$codec, $representation];
    }

    /** @param array<array-key, mixed> $context */
    private function failure(#[\SensitiveParameter] string $type, string $reason, #[\SensitiveParameter] array $context = [], ?string $inputClass = null): IdentifierSerializationException
    {
        return new IdentifierSerializationException(
            $type,
            $reason,
            Messages::text($type, $reason, $this->translator),
            is_string($context['deserialization_path'] ?? null) ? $context['deserialization_path'] : null,
            $inputClass === null ? null : ['string', $inputClass],
        );
    }

    private function configuration(string $reason, ?string $type = null): SerializationConfigurationException
    {
        return new SerializationConfigurationException($reason, Messages::text($type, $reason, $this->translator));
    }
}
