<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\Doctrine;

use Doctrine\DBAL\Types\Type;
use LogicException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Validate before Doctrine registers the first type, then return those exact instances.
 *
 * @internal
 *
 * @implements ServiceProviderInterface<Type>
 */
final class GuardedTypeProvider implements ServiceProviderInterface
{
    /** @var array<string, Type>|null */
    private ?array $types = null;

    /** @param ServiceProviderInterface<mixed> $provider */
    public function __construct(#[\SensitiveParameter] private readonly ServiceProviderInterface $provider)
    {
    }

    public function has(string $id): bool
    {
        return $this->provider->has($id);
    }

    public function get(string $id): Type
    {
        return $this->types()[$id] ?? throw new ServiceNotFoundException($id);
    }

    public function getProvidedServices(): array
    {
        return array_map(static fn (Type $type): string => $type::class, $this->types());
    }

    /** @return array<string, Type> */
    private function types(): array
    {
        if ($this->types === null) {
            $types = [];
            foreach (array_keys($this->provider->getProvidedServices()) as $name) {
                $type = $this->provider->get($name);
                if (! $type instanceof Type) {
                    throw new LogicException('A configured Doctrine type service must provide a DBAL type.');
                }
                $types[$name] = $type;
            }
            IdentifierConnectionFactory::assertConfiguredTypes(array_map(static fn (Type $type): string => $type::class, $types));
            $this->types = $types;
        }

        return $this->types;
    }
}
