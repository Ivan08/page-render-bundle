<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Collections: simple (tags), read-only (labels) and nested (members with phones).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class TeamType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('tags', CollectionType::class, [
                'entry_type' => TextType::class,
                'entry_options' => ['label' => 'Tag'],
                'allow_add' => true,
                'allow_delete' => true,
            ])
            ->add('labels', CollectionType::class, ['entry_type' => TextType::class])
            ->add('members', CollectionType::class, [
                'entry_type' => MemberType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'prototype_name' => '__member__',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_protection' => false]);
    }
}
