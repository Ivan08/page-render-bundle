<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Form used by the tabbed form tests (CSRF protection on by default).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['constraints' => [new NotBlank()]])
            ->add('email', EmailType::class, ['required' => false, 'constraints' => [new Email()]])
            ->add('bio', TextareaType::class, ['required' => false])
            ->add('active', CheckboxType::class, ['required' => false])
            ->add('address', AddressType::class)
            ->add('seoTitle', TextType::class, ['required' => false, 'constraints' => [new NotBlank()]])
            ->add('seoDescription', TextareaType::class, ['required' => false])
            ->add('notes', TextareaType::class, ['required' => false, 'constraints' => [new NotBlank()]])
            ->add('internal', HiddenType::class, ['required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_protection' => true]);
    }
}
