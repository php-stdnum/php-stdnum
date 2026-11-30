<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\Form\Type;

use DateTimeImmutable;
use Stdnum\Symfony\Form\DataTransformer\IdentifierToStringTransformer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use UnitEnum;

/** An editable text field selecting exactly one registered identifier. */
final class IdentifierType extends AbstractType
{
    /** @param array{identifier_type: string, identifier_options: array<string, mixed>, identifier_now: ?DateTimeImmutable, identifier_format: ?UnitEnum} $options */
    public function buildForm(#[\SensitiveParameter] FormBuilderInterface $builder, #[\SensitiveParameter] array $options): void
    {
        $builder->addViewTransformer(new IdentifierToStringTransformer(
            $options['identifier_type'],
            $options['identifier_options'],
            $options['identifier_now'],
            $options['identifier_format'],
        ));
    }

    public function configureOptions(#[\SensitiveParameter] OptionsResolver $resolver): void
    {
        $resolver->setRequired('identifier_type');
        $resolver->setDefaults([
            'identifier_options' => [],
            'identifier_now' => null,
            'identifier_format' => null,
            'data_class' => null,
            'empty_data' => null,
            'trim' => false,
            'invalid_message' => 'The value is not a valid identifier.',
        ]);
        $resolver->setAllowedTypes('identifier_type', 'string');
        $resolver->setAllowedTypes('identifier_options', 'array');
        $resolver->setAllowedTypes('identifier_now', ['null', DateTimeImmutable::class]);
        $resolver->setAllowedTypes('identifier_format', ['null', UnitEnum::class]);
        $resolver->setAllowedValues('trim', [false]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'stdnum_identifier';
    }
}
