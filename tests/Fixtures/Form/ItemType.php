<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Form;

use PageRender\Tests\Fixtures\Model\Status;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * A typical edit form: text with help and a FormType class, textarea, radios, select, checkbox, checkbox list, date, hidden.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ItemType extends AbstractType
{
    public const array TAGS = ['PHP' => 'php', 'Twig' => 'twig', 'Symfony' => 'symfony', 'Doctrine' => 'doctrine', 'Tailwind' => 'tailwind', 'Turbo' => 'turbo'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Title',
                'help' => 'Shown in lists',
                'attr' => ['class' => 'js-title', 'placeholder' => 'Item title'],
                'constraints' => [new NotBlank(), new Length(max: 20)],
            ])
            ->add('description', TextareaType::class, ['label' => 'Description', 'required' => false])
            ->add('status', EnumType::class, ['class' => Status::class, 'expanded' => true, 'label' => 'Status'])
            ->add('priority', ChoiceType::class, ['choices' => ['Low' => 'low', 'High' => 'high'], 'placeholder' => 'Choose', 'required' => false])
            ->add('active', CheckboxType::class, ['label' => 'Active', 'required' => false])
            ->add('tags', ChoiceType::class, ['choices' => self::TAGS, 'expanded' => true, 'multiple' => true, 'required' => false])
            ->add('publishedAt', DateType::class, ['widget' => 'single_text', 'required' => false, 'label' => 'Published at'])
            ->add('ref', HiddenType::class, ['required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_protection' => false]);
    }
}
