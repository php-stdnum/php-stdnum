<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Laravel\Resources;

use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\AbstractCursorPaginator;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;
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
use UnitEnum;

/**
 * Opt-in HTTP envelope. Only already-presented text is retained, never the source
 * object. Applications select the representation and authorize its disclosure.
 * This does not change Eloquent serialization or any other application Resource.
 */
final class IdentifierResource extends JsonResource
{
    /** Keep per-Resource wrapping independent of the application base Resource. */
    public static $wrap = 'data';

    /** @var array{type:string,value:string,metadata?:array<string,mixed>} */
    private array $envelope;

    private string $representation;

    /** @param list<string> $metadata Explicit public registry/branch metadata fields. */
    public function __construct(
        #[\SensitiveParameter] mixed $identifier,
        #[\SensitiveParameter] string|UnitEnum $representation = 'canonical',
        #[\SensitiveParameter] array $metadata = [],
    ) {
        $presenter = new IdentifierPresenter();
        try {
            try {
                $value = $presenter->present($identifier, $representation);
            } catch (InvalidArgumentException) {
                throw new IdentifierResourceConfigurationException('unsupported_representation', is_object($identifier) ? Registry::idFor($identifier::class) : null);
            }
            // present() has established exact registered-object membership.
            if (! $identifier instanceof Validator) {
                throw new \LogicException('The registered identifier has an incompatible contract.');
            }
            $envelope = ['type' => Registry::idFor($identifier::class), 'value' => $value];
            if ($metadata !== []) {
                try {
                    $envelope['metadata'] = $presenter->metadata($identifier, $metadata);
                } catch (InvalidArgumentException) {
                    throw new IdentifierResourceConfigurationException('invalid_context', $envelope['type']);
                }
            }
        } catch (PresentationException $exception) {
            throw new IdentifierResourceException($exception->reason, $exception->type);
        }
        $this->representation = is_string($representation) ? $representation : strtolower($representation->name);
        $this->envelope = $envelope;
        parent::__construct($envelope);
    }

    /** Collection keys are data, never authorization to disclose an identifier. */
    public static function collection(#[\SensitiveParameter] $resource, #[\SensitiveParameter] string|UnitEnum $representation = 'canonical'): AnonymousResourceCollection
    {
        $paginated = $resource instanceof AbstractPaginator || $resource instanceof AbstractCursorPaginator;
        $items = $paginated ? $resource->getCollection() : Collection::wrap($resource);
        $resources = $items->map(static fn (#[\SensitiveParameter] mixed $identifier, #[\SensitiveParameter] mixed $key = null): self => new self($identifier, $representation));
        if ($paginated) {
            $resource = clone $resource;
            $resource->setCollection($resources);
        } else {
            $resource = $resources;
        }

        return parent::collection($resource);
    }

    /** Protect the convenience factory without passing its inputs through a host frame. */
    public static function make(#[\SensitiveParameter] ...$parameters): self
    {
        $names = ['identifier', 'representation', 'metadata'];
        $seen = [];
        foreach (array_keys($parameters) as $key) {
            $name = is_int($key) ? ($names[$key] ?? null) : $key;
            if ($name === null || ! in_array($name, $names, true) || isset($seen[$name])) {
                throw new IdentifierResourceConfigurationException('invalid_context');
            }
            $seen[$name] = true;
        }
        if (! isset($seen['identifier'])) {
            throw new IdentifierResourceConfigurationException('invalid_context');
        }

        return new self(...$parameters);
    }

    /** @param list<string> $metadata */
    public static function masked(#[\SensitiveParameter] mixed $identifier, #[\SensitiveParameter] array $metadata = []): ?self
    {
        return $identifier === null ? null : new self($identifier, 'masked', $metadata);
    }

    /** @param list<string> $metadata */
    public static function canonical(#[\SensitiveParameter] mixed $identifier, #[\SensitiveParameter] array $metadata = []): ?self
    {
        return $identifier === null ? null : new self($identifier, 'canonical', $metadata);
    }

    /** @param list<string> $metadata */
    public static function native(#[\SensitiveParameter] mixed $identifier, #[\SensitiveParameter] string|UnitEnum $format, #[\SensitiveParameter] array $metadata = []): self
    {
        // The ordinary constructor establishes exact registry membership and
        // safe presentation first. This factory additionally requires an actual
        // native case: semantic canonical and missing-mask fallback are separate APIs.
        $resource = new self($identifier, $format, $metadata);
        $class = Registry::resolve($resource->envelope['type'])['class'];
        $native = (new ReflectionMethod($class, 'format'))->getParameters()[0]->getType();
        if ($native instanceof ReflectionNamedType) {
            $enum = $native->getName();
            if (is_a($enum, UnitEnum::class, true)) {
                foreach ($enum::cases() as $case) {
                    if ($format === $case || $format === strtolower($case->name)) {
                        return $resource;
                    }
                }
            }
        }
        throw new IdentifierResourceConfigurationException('unsupported_representation', $resource->envelope['type']);
    }

    /**
     * Strings require an explicit allowlisted type; this factory never coerces objects.
     *
     * @param list<string> $metadata
     * @param array<string,mixed> $options Trusted named native parser options.
     */
    public static function fromString(
        #[\SensitiveParameter] string $type,
        #[\SensitiveParameter] mixed $value,
        #[\SensitiveParameter] string|UnitEnum $representation = 'canonical',
        #[\SensitiveParameter] array $metadata = [],
        #[\SensitiveParameter] array $options = [],
        ?DateTimeImmutable $now = null,
    ): self {
        $id = null;
        try {
            $id = Registry::resolve($type)['id'];
            $codec = new IdentifierCodec($type, $options, $now);
        } catch (InvalidArgumentException) {
            throw new IdentifierResourceConfigurationException('invalid_context', $id);
        }
        if (! is_string($value)) {
            $wrong = is_object($value) && $value instanceof Validator && $value::class !== $codec->class
                && in_array($value::class, array_column(Registry::all(), 'class'), true);
            throw new IdentifierResourceException($wrong ? 'wrong_identifier_type' : 'invalid_type', $codec->id);
        }
        try {
            $identifier = $codec->parse($value);
        } catch (InvalidNumberException $exception) {
            throw new IdentifierResourceException(ReasonCode::for($exception->reason), $codec->id);
        } catch (InputTypeException $exception) {
            throw new IdentifierResourceException($exception->reason, $codec->id);
        }

        return new self($identifier, $representation, $metadata);
    }

    /** @return array{type:string,value:string,metadata?:array<string,mixed>} */
    public function toArray(#[\SensitiveParameter] Request $request): array
    {
        return $this->envelope;
    }

    /** The request is input-bearing even when this callback only delegates to Laravel. */
    public function toResponse(#[\SensitiveParameter] $request)
    {
        return parent::toResponse($request);
    }

    /** @return array{type:string,representation:string} */
    public function __debugInfo(): array
    {
        return ['type' => $this->envelope['type'], 'representation' => $this->representation];
    }
}
